<?php
namespace App\Services\Assistant;

use App\Models\{Property, Unit};
use Illuminate\Support\Collection;

/**
 * Resolves property / unit references ONLY among the records the user may see. An unknown name and a
 * name that belongs to an unauthorised property produce the same answer, so nothing leaks.
 * Ambiguity is reported, never guessed.
 */
final class EntityResolver
{
    private const GENERIC = ['عقار', 'العقار', 'عماره', 'العماره', 'عمارت', 'برج', 'البرج', 'مبنى', 'المبنى', 'مبني', 'المبني', 'مجمع', 'المجمع', 'بنايه', 'البنايه', 'فيلا', 'الفيلا', 'property', 'building', 'tower'];

    private ?Collection $visible = null;

    public function __construct(private AssistantScope $scope) {}

    private function visible(): Collection
    {
        if ($this->visible === null) {
            $q = Property::where('company_id', $this->scope->companyId());
            $this->scope->byProperty($q, 'id');
            $this->visible = $q->orderBy('id')->limit(3000)->get(['id', 'name', 'city'])->map(function ($p) {
                $norm = ArabicText::normalize($p->name);
                $core = trim(preg_replace('/^(?:(?:'.implode('|', array_map(fn ($g) => preg_quote(ArabicText::normalize($g), '/'), self::GENERIC)).')\s+)+/u', '', $norm));
                $p->setAttribute('norm', $norm);
                $p->setAttribute('core', preg_replace('/^ال/u', '', $core));
                return $p;
            });
        }
        return $this->visible;
    }

    /** @return array{status:'none'|'one'|'many'|'ordinal', property?:Property, candidates?:Collection} */
    public function property(string $q): array
    {
        $phrase = fn (string $needle) => $needle !== '' && preg_match('/(?:^|\s)(?:و|ف|ب|ل)?(?:ال)?'.preg_quote($needle, '/').'(?:\s|$)/u', $q) === 1;
        $exactFull = $this->visible()->filter(fn ($p) => mb_strlen($p->norm) >= 3 && $phrase($p->norm));
        if ($exactFull->count() === 1) return ['status' => 'one', 'property' => $exactFull->first()];
        $core = $this->visible()->filter(fn ($p) => mb_strlen($p->core) >= 3 && $phrase($p->core));
        if ($exactFull->count() > 1 || $core->count() > 1) return ['status' => 'many', 'candidates' => ($exactFull->count() > 1 ? $exactFull : $core)->values()];
        if ($core->count() === 1) return ['status' => 'one', 'property' => $core->first()];
        // One typo in a single-word name of 5+ letters («الانوا» / «الأنوار»).
        $tokens = array_map(fn ($t) => preg_replace('/^(?:و|ف|ب|ل)?ال/u', '', $t), ArabicText::tokens($q));
        $fuzzy = $this->visible()->filter(function ($p) use ($tokens) {
            if (mb_strlen($p->core) < 5 || str_contains($p->core, ' ')) return false;
            foreach ($tokens as $t) if (mb_strlen($t) >= 4 && ArabicText::distance($t, $p->core) <= 1) return true;
            return false;
        });
        if ($fuzzy->count() === 1) return ['status' => 'one', 'property' => $fuzzy->first()];
        if ($fuzzy->count() > 1) return ['status' => 'many', 'candidates' => $fuzzy->values()];
        if (preg_match('/(?:عقار|عماره|مبنى|مبني|برج)\s+(?:ال)?(?:اول|ثاني|ثالث|رابع|اخير)(?:\s|$)/u', $q)) return ['status' => 'ordinal', 'candidates' => $this->visible()->take(8)->values()];
        return ['status' => 'none'];
    }

    /** Does the question try to name a property (so «not found» must be reported instead of a company-wide answer)? */
    public function namesProperty(string $q): ?string
    {
        if (preg_match('/(?:^|\s)(?:عقار|العقار|عماره|العماره|عمارة|برج|البرج|مبنى|المبنى|مجمع|المجمع)\s+([^\s]{3,}(?:\s[^\s]{3,})?)/u', $q, $m)) {
            $name = trim($m[1]);
            $stop = '/^(?:في|خلال|عن|من|هذا|هذه|الشهر|اليوم|كم|كامل|كل|الكل|ككل|المؤجره|الموجره|المتاحه|الفاضيه|يحقق|حقق|عليه|فيه|صرف|صرفنا|مصروف|مصاريف|مصروفات|الاول|الثاني|الاخير|هالشهر|الحالي|السابق|الماضي|اللي|التي|الذي|افضل|اسوا|اعلى|اقل|حسب|بحسب|لدي|لدينا|عندي|عندنا|المسؤول|الحارس)(?:\s|$)/u';
            if (preg_match($stop, $name)) return null;
            return $name;
        }
        return null;
    }

    /** @return array{status:'none'|'one'|'many', unit?:Unit, candidates?:Collection, code?:string} */
    public function unit(string $q, ?int $propertyId = null): array
    {
        if (!preg_match('/(?:^|\s)(?:ال)?(?:شقه|شقة|وحده|محل|مكتب|فيلا|unit|flat|apartment)\s*(?:رقم\s*)?([a-z]{0,3}\s?\d{1,6}[a-z]?|\d{1,6})(?:\s|$)/u', $q, $m)) return ['status' => 'none'];
        $code = trim($m[1]);
        $variants = array_unique([$code, str_replace(' ', '-', $code), str_replace(' ', '', $code)]);
        $uq = Unit::where('company_id', $this->scope->companyId())
            ->where(fn ($w) => $w->whereIn(\Illuminate\Support\Facades\DB::raw('LOWER(code)'), $variants)->orWhereRaw("LOWER(REPLACE(code,'-',' ')) = ?", [$code]));
        $this->scope->byProperty($uq);
        if ($propertyId) $uq->where('property_id', $propertyId);
        $units = $uq->with('property:id,name')->limit(6)->get();
        if ($units->count() === 1) return ['status' => 'one', 'unit' => $units->first(), 'code' => $code];
        if ($units->count() > 1) return ['status' => 'many', 'candidates' => $units, 'code' => $code];
        return ['status' => 'none', 'code' => $code];
    }
}
