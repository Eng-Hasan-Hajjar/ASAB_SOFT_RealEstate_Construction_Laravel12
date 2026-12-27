<?php

namespace App\Support;

use InvalidArgumentException;
use RuntimeException;

final class AgentPublicKnowledge
{
    const MAX_BYTES = 300000;
    const COMPANY_ID = 2;
    const COMPANY_SLUG = 'omar-realestate';
    const COMPANY_KEY = 'aswar-alkhaleej';

    public static function permitted(?string $role, int $userCompany, bool $userActive, string $slug, bool $companyActive, bool $acting): bool
    {
        return !$acting && $userActive && $companyActive && $userCompany === self::COMPANY_ID &&
            $slug === self::COMPANY_SLUG && in_array($role, ['company_admin','manager'], true);
    }

    private static function fields(object $object, array $keys): bool
    {
        $actual = array_keys(get_object_vars($object));
        sort($actual); sort($keys);
        return $actual === $keys;
    }

    public static function parse(string $json): array
    {
        if (strlen($json) > self::MAX_BYTES) throw new InvalidArgumentException('حجم JSON يتجاوز 300 كيلوبايت.');
        try { $d = json_decode($json, false, 16, JSON_THROW_ON_ERROR); }
        catch (\JsonException $e) { throw new InvalidArgumentException('ملف JSON غير صالح.'); }
        if (!is_object($d) || !self::fields($d, ['schema_version','company','items']) ||
            $d->schema_version !== 1 || $d->company !== self::COMPANY_KEY ||
            !is_array($d->items) || count($d->items)>200) {
            throw new InvalidArgumentException('بنية الملف أو رمز الشركة غير صالح؛ الحد 200 معلومة.');
        }
        $items=[]; $seen=[];
        foreach ($d->items as $x) {
            if (!is_object($x) || !self::fields($x,['id','title','answer','approved_public']) ||
                !is_string($x->id) || !preg_match('/\A[A-Za-z0-9_-]{1,40}\z/D',$x->id) ||
                isset($seen[$x->id]) || $x->approved_public !== true) {
                throw new InvalidArgumentException('معرّف مكرر أو غير صالح، أو معلومة غير مصرح بنشرها للعموم.');
            }
            foreach (['title'=>160,'answer'=>1800] as $k=>$max) {
                if (!is_string($x->$k) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u',$x->$k) ||
                    trim($x->$k)==='' || mb_strlen($x->$k,'UTF-8')>$max) {
                    throw new InvalidArgumentException('عنوان أو إجابة فارغة أو أطول من الحد المسموح.');
                }
            }
            $seen[$x->id]=true;
            $items[]=['id'=>$x->id,'title'=>$x->title,'answer'=>$x->answer,'approved_public'=>true];
        }
        $doc=['schema_version'=>1,'company'=>self::COMPANY_KEY,'items'=>$items];
        if (strlen(self::encode($doc))>self::MAX_BYTES) throw new InvalidArgumentException('حجم المعرفة بعد التحقق يتجاوز الحد.');
        return $doc;
    }
    public static function encode(array $doc): string
    {
        return json_encode($doc, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
    public static function directory(): string { return storage_path('app/private/asab-agent-public'); }
    private static function read(string $name): ?array
    {
        if (!in_array($name,['company-2.json','baseline.json','sync-status.json'],true)) throw new RuntimeException('Invalid file');
        $path=self::directory().'/'.$name;
        if (is_link($path)) throw new RuntimeException('Unsafe storage');
        if (!is_file($path)) return null;
        $raw=file_get_contents($path,false,null,0,self::MAX_BYTES+4097);
        if ($raw===false || strlen($raw)>self::MAX_BYTES+4096) throw new RuntimeException('Invalid storage');
        $value=json_decode($raw,true,32,JSON_THROW_ON_ERROR);
        if (!is_array($value)) throw new RuntimeException('Invalid storage');
        return $value;
    }
    public static function publication(): ?array
    {
        $p=self::read('company-2.json');
        if ($p===null) return null;
        if (($p['version']??null)!==1 || ($p['company_id']??null)!==2 ||
            !is_string($p['revision']??null) || !preg_match('/\A[a-f0-9]{32}\z/D',$p['revision']) ||
            !is_int($p['published_at']??null) || !is_int($p['approved_by']??null)) throw new RuntimeException('Invalid publication');
        $p['knowledge']=self::parse(self::encode($p['knowledge']??[]));
        return $p;
    }
    public static function baseline(): array
    {
        $v=self::read('baseline.json');
        return $v===null ? ['schema_version'=>1,'company'=>self::COMPANY_KEY,'items'=>[]] : self::parse(self::encode($v));
    }
    public static function status(): ?array { return self::read('sync-status.json'); }
    public static function publish(array $doc, int $user, ?string $base, callable $audit): string
    {
        $dir=self::directory();
        if (!is_dir($dir) || is_link($dir)) throw new RuntimeException('Knowledge directory not provisioned');
        $doc=self::parse(self::encode($doc));
        $lockPath=$dir.'/publish.lock';
        if (is_link($lockPath)) throw new RuntimeException('Unsafe lock');
        $lock=fopen($lockPath,'c');
        if ($lock===false) throw new RuntimeException('Cannot lock');
        $temp=null;
        try {
            if (!flock($lock,LOCK_EX)) throw new RuntimeException('Cannot lock');
            $old=self::publication();
            if (($old['revision']??null)!==$base) throw new InvalidArgumentException('نشر مدير آخر نسخة جديدة. أعد المعاينة ثم النشر.');
            $revision=bin2hex(random_bytes(16));
            $payload=self::encode(['version'=>1,'company_id'=>2,'revision'=>$revision,'published_at'=>time(),'approved_by'=>$user,'knowledge'=>$doc]);
            $temp=tempnam($dir,'.publish-');
            if ($temp===false || dirname($temp)!==$dir) throw new RuntimeException('Cannot stage document');
            if (!chmod($temp,0600) || file_put_contents($temp,$payload)!==strlen($payload)) throw new RuntimeException('Cannot write document');
            // Record the authorized request before committing the file. No FAQ content or credentials in audit.
            $audit($revision,count($doc['items']));
            if (!rename($temp,$dir.'/company-2.json')) throw new RuntimeException('Cannot commit document');
            $temp=null;
            return $revision;
        } finally {
            if (is_string($temp) && is_file($temp)) unlink($temp);
            flock($lock,LOCK_UN); fclose($lock);
        }
    }
}
