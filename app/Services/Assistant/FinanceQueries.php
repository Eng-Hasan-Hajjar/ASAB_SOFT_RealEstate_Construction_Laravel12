<?php
namespace App\Services\Assistant;

use App\Models\{BrokerageCommission, FinancialAccount, LedgerEntry, Property, QuickReceipt, SecurityDeposit, Voucher};
use App\Support\FinanceClassification;
use Illuminate\Support\Facades\DB;

/**
 * Money questions. Rules applied everywhere:
 *  - due ≠ collected: dues come from invoices, cash from posted payments / the ledger;
 *  - refundable deposits and owner trust money are never revenue; commission is never rent;
 *  - cash↔bank transfers are excluded from revenue/expense; voided vouchers net out via their reversal.
 */
final class FinanceQueries extends Queries
{
    /** Open-invoice balances (amount − posted payments), aggregated in SQL; optionally only overdue. */
    private function invoiceBalances(array $e, bool $overdueOnly, ?array $duePeriod = null)
    {
        $c = $this->s->companyId();
        $paid = DB::table('payments')->where('company_id', $c)->selectRaw('invoice_id, SUM(amount) AS paid')->groupBy('invoice_id');
        $q = DB::table('invoices')->where('invoices.company_id', $c)->whereIn('invoices.status', ['unpaid', 'partially_paid'])
            ->leftJoinSub($paid, 'p', 'p.invoice_id', '=', 'invoices.id')
            ->leftJoin('leases', 'leases.id', '=', 'invoices.lease_id')->leftJoin('units', 'units.id', '=', 'leases.unit_id')
            ->leftJoin('contacts', 'contacts.id', '=', 'invoices.contact_id');
        if ($overdueOnly) $q->whereDate('invoices.due_on', '<', today()->toDateString());
        if ($duePeriod) $q->whereBetween('invoices.due_on', [$duePeriod['from'], $duePeriod['to']]);
        if ($this->s->propertyIds !== null) $q->whereIn('units.property_id', $this->s->propertyIds ?: [-1]);
        if ($u = $this->unit($e)) $q->where('units.id', $u->id); elseif ($p = $this->property($e)) $q->where('units.property_id', $p->id);
        return $q;
    }

    private const BAL = '(invoices.amount - COALESCE(p.paid, 0))';

    public function overdueRent(array $e): Answer
    {
        if ($no = $this->financeOnly('overdue_rent')) return $no;
        $bal = self::BAL;
        $tot = (clone $this->invoiceBalances($e, true))->selectRaw("SUM(CASE WHEN $bal > 0.0004 THEN $bal ELSE 0 END) AS total, COUNT(CASE WHEN $bal > 0.0004 THEN 1 END) AS n, COUNT(DISTINCT CASE WHEN $bal > 0.0004 THEN invoices.contact_id END) AS tenants")->first();
        $rows = (clone $this->invoiceBalances($e, true))->whereRaw("$bal > 0.0004")
            ->selectRaw("invoices.contact_id, MAX(contacts.name) AS name, COUNT(*) AS n, SUM($bal) AS balance, MIN(invoices.due_on) AS oldest")
            ->groupBy('invoices.contact_id')->orderByDesc('balance')->limit(10)->get();
        $url = route('invoices.index', ['status' => 'overdue'] + $this->loc($e));
        if (!(int) $tot->n) return Answer::make('لا توجد مستحقات إيجار متأخرة غير مسددة في '.$this->where($e).' حتى اليوم '.today()->toDateString().'.', 'overdue_rent')
            ->method('استحقاقات إيجارية (مطالبات مالية داخلية) غير ملغاة تاريخ استحقاقها قبل اليوم وما زال عليها رصيد بعد الدفعات المرحّلة.')->source('المستحقات المتأخرة', $url);
        $text = 'المستأجرون المتأخرون عن السداد في '.$this->where($e).': '.$tot->tenants.' مستأجراً، على '.$tot->n.' مستحقاً، بإجمالي متأخرات '.$this->money($tot->total).' حتى اليوم '.today()->toDateString().'.';
        foreach ($rows->take(5) as $r) $text .= "\n".'• '.($r->name ?: 'بدون اسم').' — '.$this->money($r->balance).' (أقدم استحقاق '.$r->oldest.')';
        return Answer::make($text, 'overdue_rent')->title('متأخرات الإيجار')
            ->table(['المستأجر', 'عدد المستحقات', 'الرصيد المتأخر', 'أقدم استحقاق'], $rows->map(fn ($r) => [$r->name ?: '—', $r->n, $this->money($r->balance), $r->oldest])->all(), (int) $tot->tenants)
            ->method('الرصيد = قيمة المستحق − الدفعات المرحّلة عليه، للمستحقات غير المسددة التي تجاوزت تاريخ استحقاقها. القيمة المستحقة ليست مبلغاً مقبوضاً.')
            ->filter('النطاق', $this->where($e))->source('المستحقات المتأخرة بنفس الفلتر', $url)->details($url)
            ->caveat('سجلات الإيجار التاريخية المستوردة غير المعتمدة لا تدخل في الحساب، وغيابها لا يعني إبراء ذمة.')
            ->suggest('ما مستحقات المستأجر: '.($rows->first()->name ?? 'الاسم الكامل').'؟', 'كم قبضنا هذا الشهر؟');
    }

    public function unpaidInvoices(array $e): Answer
    {
        if ($no = $this->financeOnly('unpaid_invoices')) return $no;
        $bal = self::BAL;
        $sum = fn ($overdue) => (clone $this->invoiceBalances($e, $overdue))->selectRaw("SUM(CASE WHEN $bal > 0.0004 THEN $bal ELSE 0 END) AS total, COUNT(CASE WHEN $bal > 0.0004 THEN 1 END) AS n")->first();
        $all = $sum(false); $late = $sum(true);
        $text = 'المستحقات ذات الرصيد المتبقي في '.$this->where($e).': '.(int) $all->n.' بإجمالي '.$this->money($all->total).'، منها متأخرة '.(int) $late->n.' بقيمة '.$this->money($late->total).'.';
        return Answer::make($text, 'unpaid_invoices')->title('المستحقات غير المسددة')
            ->method('الرصيد = قيمة المستحق − الدفعات المرحّلة؛ المستحقات الملغاة مستبعدة.')
            ->source('المستحقات المفتوحة', route('invoices.index', ['status' => 'open'] + $this->loc($e)))->source('المتأخرة', route('invoices.index', ['status' => 'overdue'] + $this->loc($e)))
            ->caveat('السجل التاريخي غير المعتمد ليس إبراء ذمة.');
    }

    public function collectionGap(array $e, ?array $period): Answer
    {
        if ($no = $this->financeOnly('collection_gap')) return $no;
        $period ??= PeriodParser::thisMonth();
        $c = $this->s->companyId();
        $inv = DB::table('invoices')->where('invoices.company_id', $c)->where('invoices.status', '!=', 'void')->whereBetween('invoices.due_on', [$period['from'], $period['to']])
            ->leftJoin('leases', 'leases.id', '=', 'invoices.lease_id')->leftJoin('units', 'units.id', '=', 'leases.unit_id');
        if ($this->s->propertyIds !== null) $inv->whereIn('units.property_id', $this->s->propertyIds ?: [-1]);
        if ($u = $this->unit($e)) $inv->where('units.id', $u->id); elseif ($p = $this->property($e)) $inv->where('units.property_id', $p->id);
        $due = (float) (clone $inv)->sum('invoices.amount');
        $collected = (float) DB::table('payments')->where('company_id', $c)->whereIn('invoice_id', (clone $inv)->select('invoices.id'))->sum('amount');
        if ($due <= 0) return Answer::make(self::NO_RECORDS, 'collection_gap')->period($period);
        $gap = max(0, $due - $collected);
        return Answer::make('مستحقات '.$this->where($e).' التي يقع استحقاقها في الفترة: '.$this->money($due).'، المحصّل منها حتى الآن '.$this->money($collected).' (نسبة تحصيل '.$this->pct($collected, $due).')، وفجوة التحصيل '.$this->money($gap).'.', 'collection_gap')
            ->period($period)->method('فجوة التحصيل = مستحقات الفترة (غير الملغاة) − الدفعات المرحّلة على تلك المستحقات نفسها حتى اليوم.')
            ->source('مستحقات الفترة', route('invoices.index', ['due_from' => $period['from'], 'due_to' => $period['to']] + $this->loc($e)));
    }

    public function receipts(string $q, array $e, ?array $period): Answer
    {
        if ($no = $this->financeOnly('receipts')) return $no;
        $period ??= PeriodParser::thisMonth();
        $c = $this->s->companyId();
        $qr = $this->throughUnit(QuickReceipt::where('company_id', $c)->whereNull('voided_at')->whereBetween('paid_on', [$period['from'], $period['to']]), $e, 'lease.unit');
        $vr = $this->located(Voucher::where('company_id', $c)->where('voucher_type', 'receipt')->where('status', 'posted')->whereBetween('voucher_date', [$period['from'], $period['to']]), $e);
        $qrN = (clone $qr)->count(); $qrSum = (float) (clone $qr)->sum('amount');
        $vrN = (clone $vr)->count(); $vrSum = (float) (clone $vr)->sum('amount');
        $ledger = $this->located(LedgerEntry::where('ledger_entries.company_id', $c), $e, 'ledger_entries.property_id', 'ledger_entries.unit_id')->whereBetween('ledger_entries.posted_on', [$period['from'], $period['to']]);
        $classes = FinanceClassification::totals(clone $ledger);
        $byType = (clone $ledger)->where('ledger_entries.direction', 'in')->whereNull('ledger_entries.transfer_group')
            ->join('financial_accounts', 'financial_accounts.id', '=', 'ledger_entries.financial_account_id')
            ->selectRaw('financial_accounts.type AS t, SUM(ledger_entries.amount) AS total')->groupBy('financial_accounts.type')->pluck('total', 't');
        if ($qrN + $vrN === 0 && $classes['cash_in'] <= 0) return Answer::make(self::NO_RECORDS, 'receipts')->period($period)->filter('النطاق', $this->where($e))
            ->source('سجل السندات', route('vouchers.index', ['type' => 'receipt', 'from' => $period['from'], 'to' => $period['to']] + $this->loc($e)));
        $text = 'المقبوضات في '.$this->where($e).': سندات قبض إيجار '.$qrN.' بقيمة '.$this->money($qrSum).'، وسندات قبض مباشرة '.$vrN.' بقيمة '.$this->money($vrSum).'.'
            ."\n".'من الدفتر: إيرادات تشغيلية '.$this->money($classes['revenue']).'، تأمينات مقبوضة (التزام) '.$this->money($classes['deposit']).'، أموال ملاك (أمانات) '.$this->money($classes['owner']).'. نقداً '.$this->money($byType['cash'] ?? 0).' وبنكياً '.$this->money($byType['bank'] ?? 0).'.';
        $rows = collect();
        foreach ((clone $qr)->with('contact:id,name')->latest('paid_on')->latest('id')->limit(10)->get() as $r) $rows->push([$r->number ?? ('QR-'.$r->id), 'قبض إيجار', $r->contact?->name, $r->paid_on?->format('Y-m-d'), $this->money($r->amount)]);
        foreach ((clone $vr)->latest('voucher_date')->latest('id')->limit(10)->get() as $v) $rows->push([$v->number, $v->kindLabel(), $v->party_name, $v->voucher_date?->format('Y-m-d'), $this->money($v->amount)]);
        return Answer::make($text, 'receipts')->title('سندات القبض والمقبوضات')->period($period)
            ->table(['الرقم', 'النوع', 'الطرف', 'التاريخ', 'المبلغ'], $rows->sortByDesc(3)->values()->all(), $qrN + $vrN)
            ->method('سندات القبض غير الملغاة في الفترة؛ وتصنيف الدفتر يفصل الإيراد عن التأمين وأموال الملاك، ويستبعد التحويل بين الصندوق والبنك.')
            ->filter('النطاق', $this->where($e))
            ->source('سندات القبض المباشرة', route('vouchers.index', ['type' => 'receipt', 'status' => 'posted', 'from' => $period['from'], 'to' => $period['to']] + $this->loc($e)))
            ->source('الحركات الواردة في الدفتر', route('finance.index', ['from' => $period['from'], 'to' => $period['to'], 'direction' => 'in'] + $this->loc($e)))
            ->source('قبض الإيجار السريع', route('quick-receipt.index'))
            ->caveat('سندات قبض الإيجار والسندات المباشرة تظهر كذلك في الدفتر؛ الأرقام أعلاه أوجه مختلفة للمبالغ نفسها ولا تُجمع معاً.');
    }

    /** Net operating expense (out − in for expense categories) for a period; optionally limited to categories. */
    private function expenseTotals(array $e, array $period, ?array $cats): array
    {
        $q = $this->located(LedgerEntry::where('company_id', $this->s->companyId()), $e)->whereBetween('posted_on', [$period['from'], $period['to']])->whereNull('transfer_group');
        if ($cats) $q->whereIn('category', $cats);
        $rows = (clone $q)->selectRaw('category, direction, SUM(amount) AS total, COUNT(*) AS n')->groupBy('category', 'direction')->get();
        $by = []; $n = 0;
        foreach ($rows as $r) {
            if (FinanceClassification::classOf($r->category, $r->direction) !== 'expense') continue;
            $by[$r->category] = ($by[$r->category] ?? 0) + ($r->direction === 'out' ? 1 : -1) * (float) $r->total;
            if ($r->direction === 'out') $n += (int) $r->n;
        }
        arsort($by);
        $general = null;
        if (!$this->property($e) && !$this->unit($e) && !$this->s->restricted()) {
            $g = LedgerEntry::where('company_id', $this->s->companyId())->whereNull('property_id')->whereBetween('posted_on', [$period['from'], $period['to']]);
            if ($cats) $g->whereIn('category', $cats);
            $general = FinanceClassification::totals(FinanceClassification::scopeClass($g, 'expense'))['expense'];
        }
        return ['total' => round(array_sum($by), 3), 'by' => $by, 'entries' => $n, 'general' => $general];
    }

    public function expenses(array $e, ?array $period, ?array $category, bool $compare): Answer
    {
        if ($no = $this->financeOnly('expenses')) return $no;
        $period ??= PeriodParser::thisMonth();
        $cats = $category['categories'] ?? null;
        $cur = $this->expenseTotals($e, $period, $cats);
        $vq = $this->located(Voucher::where('company_id', $this->s->companyId())->where('voucher_type', 'disbursement')->whereBetween('voucher_date', [$period['from'], $period['to']]), $e);
        if ($cats) $vq->whereIn('kind', $cats === ['salary', 'wages'] ? ['salary', 'wages'] : $cats);
        $vPosted = (clone $vq)->where('status', 'posted')->count(); $vVoided = (clone $vq)->where('status', 'voided')->count();
        $what = $category ? 'مصروفات '.$category['label'] : 'المصروفات التشغيلية';
        $links = ['from' => $period['from'], 'to' => $period['to'], 'class' => 'expense'] + $this->loc($e) + ($cats && count($cats) === 1 ? ['category' => $cats[0]] : []);
        $a = Answer::make('', $compare ? 'expense_trend' : 'expenses')->title($what)->period($period)
            ->filter('النطاق', $this->where($e))->filter('التصنيف', $category['label'] ?? 'كل المصروفات التشغيلية')
            ->method('صافي القيود المرحّلة لتصنيفات المصروف التشغيلي (المدفوع − العكوس)، دون رد التأمين وتسليم أموال الملاك والتحويلات الداخلية. السند الملغى يُلغى أثره بقيده العكسي.')
            ->source('القيود بنفس الفلتر', route('finance.index', $links))
            ->source('سندات الصرف', route('vouchers.index', ['type' => 'disbursement', 'from' => $period['from'], 'to' => $period['to']] + $this->loc($e) + ($cats && count($cats) === 1 ? ['kind' => $cats[0]] : [])))
            ->details(route('finance.index', $links))->remember(['category' => $category['key'] ?? null, 'compare' => $compare]);
        if ($cur['entries'] === 0 && !$compare) {
            $a->text = self::NO_RECORDS.' ('.$what.' — '.$this->where($e).')';
            return $a;
        }
        $a->text = 'بلغ إجمالي '.$what.' المدفوعة على '.$this->where($e).' خلال '.$period['label'].' مبلغ '.$this->money($cur['total']).'، من '.$cur['entries'].' قيد صرف مرحّل'
            .($vPosted ? '، منها '.$vPosted.' سند صرف مرحّل' : '').($vVoided ? ' (واستُبعد '.$vVoided.' سند ملغى)' : '').'.';
        if ($cur['general'] !== null && $cur['general'] > 0) $a->caveat('يشمل الإجمالي '.$this->money($cur['general']).' مصروفات عامة للشركة غير مرتبطة بعقار.');
        if ($this->s->restricted() && !$this->property($e)) $a->caveat('يقتصر على عقاراتك المخوّلة؛ المصروفات العامة للشركة غير ظاهرة لك.');
        if ($category && in_array($category['key'], ['electricity', 'water'], true)) {
            $legacy = $this->expenseTotals($e, $period, ['utilities'])['total'];
            if ($legacy > 0) $a->caveat('توجد قيود «خدمات ومرافق» عامة بقيمة '.$this->money($legacy).' غير مفصلة كهرباء/ماء ولم تُحسب هنا.');
            $a->caveat('تقدير العدادات (الاستهلاك × التعرفة) لا يُجمع مع المصروف المدفوع؛ اسأل عن «استهلاك الكهرباء» لعرضه منفصلاً.');
        }
        $rows = []; foreach (array_slice($cur['by'], 0, 10, true) as $cat => $amt) $rows[$cat] = [FinanceClassification::label($cat), $this->money($amt)];
        if ($compare) {
            $prevP = PeriodParser::previous($period);
            $prev = $this->expenseTotals($e, $prevP, $cats);
            $diff = $cur['total'] - $prev['total'];
            if ($cur['entries'] === 0 && $prev['entries'] === 0) { $a->text = self::NO_RECORDS; return $a; }
            if ($prev['total'] <= 0) $a->text .= "\n".'لا توجد مصروفات مقابلة في '.$prevP['label'].'، لذلك لا يوجد أساس موثوق لنسبة التغير.';
            else $a->text .= "\n".'مقارنة بـ'.$prevP['label'].' ('.$this->money($prev['total']).'): '.($diff > 0.0004 ? 'ارتفعت' : ($diff < -0.0004 ? 'انخفضت' : 'لم تتغير')).($diff != 0 ? ' بمقدار '.$this->money(abs($diff)).' ('.number_format(abs($diff) * 100 / $prev['total'], 1).'%)' : '').'.';
            $up = [];
            foreach (array_unique(array_merge(array_keys($cur['by']), array_keys($prev['by']))) as $cat) {
                $d = ($cur['by'][$cat] ?? 0) - ($prev['by'][$cat] ?? 0);
                $rows[$cat] = [FinanceClassification::label($cat), $this->money($cur['by'][$cat] ?? 0), $this->money($prev['by'][$cat] ?? 0), ($d >= 0 ? '+' : '−').$this->money(abs($d))];
                if ($d > 0.0004) $up[$cat] = $d;
            }
            arsort($up);
            if ($up && !$category) $a->text .= "\n".'أكثر ما ارتفع: '.implode('، ', array_map(fn ($cat) => FinanceClassification::label($cat).' (+'.$this->money($up[$cat]).')', array_slice(array_keys($up), 0, 3))).'.';
            $a->table(['التصنيف', 'الفترة الحالية', 'الفترة السابقة', 'الفرق'], array_values($rows))->filter('المقارنة مع', $prevP['label']);
        } else {
            $a->table(['التصنيف', 'المبلغ'], array_values($rows));
        }
        return $a->suggest('قارنها بالفترة السابقة', 'الكهرباء فقط', 'أي عقار يحقق أفضل صافي تدفق نقدي؟');
    }

    public function propertyRanking(string $q, array $e, ?array $period): Answer
    {
        if ($no = $this->financeOnly('property_ranking')) return $no;
        $period ??= PeriodParser::thisYear();
        $rows = $this->s->byProperty(LedgerEntry::where('company_id', $this->s->companyId())->whereNotNull('property_id'))
            ->whereBetween('posted_on', [$period['from'], $period['to']])->whereNull('transfer_group')
            ->selectRaw('property_id, category, direction, SUM(amount) AS total')->groupBy('property_id', 'category', 'direction')->get();
        if ($rows->isEmpty()) return Answer::make(self::NOT_ENOUGH.' لا توجد قيود مرتبطة بعقارات خلال '.$period['label'].'.', 'property_ranking')->period($period);
        $agg = [];
        foreach ($rows as $r) {
            $cls = FinanceClassification::classOf($r->category, $r->direction);
            $sign = in_array($cls, ['expense', 'refund'], true) ? ($r->direction === 'out' ? 1 : -1) : ($r->direction === 'in' ? 1 : -1);
            $agg[$r->property_id][$cls] = ($agg[$r->property_id][$cls] ?? 0) + $sign * (float) $r->total;
        }
        $names = Property::withTrashed()->where('company_id', $this->s->companyId())->whereIn('id', array_keys($agg))->pluck('name', 'id');
        $list = collect($agg)->map(fn ($a, $id) => ['name' => $names[$id] ?? ('#'.$id), 'rev' => $a['revenue'] ?? 0, 'exp' => $a['expense'] ?? 0, 'net' => ($a['revenue'] ?? 0) - ($a['refund'] ?? 0) - ($a['expense'] ?? 0), 'id' => $id]);
        $worst = (bool) preg_match('/(?:اسوا|اقل|ادنى|worst|lowest)/u', $q);
        $list = $worst ? $list->sortBy('net') : $list->sortByDesc('net');
        $top = $list->first();
        $a = Answer::make(($worst ? 'أقل' : 'أعلى').' عقار في صافي التدفق التشغيلي خلال '.$period['label'].': «'.$top['name'].'» بصافي '.$this->money($top['net']).' (إيرادات تشغيلية '.$this->money($top['rev']).' − مصروفات تشغيلية '.$this->money($top['exp']).').', 'property_ranking')
            ->title('ترتيب العقارات حسب صافي التدفق التشغيلي')->period($period)
            ->table(['العقار', 'إيرادات تشغيلية', 'مصروفات تشغيلية', 'صافي التدفق'], $list->take(10)->map(fn ($r) => [$r['name'], $this->money($r['rev']), $this->money($r['exp']), $this->money($r['net'])])->values()->all(), $list->count())
            ->method('لكل عقار: إيجار + سعي + رسوم (صافي العكوس) − المصروفات التشغيلية المرتبطة به. التأمينات وأموال الملاك والتحويلات مستبعدة.')
            ->caveat('هذا صافي تدفق نقدي تشغيلي وليس صافي ربح محاسبي؛ لا يشمل الإهلاك ولا الالتزامات غير المسجلة ولا المصروفات العامة غير الموزعة على العقارات.')
            ->source('تقرير الحركات المالية', route('finance.index', ['from' => $period['from'], 'to' => $period['to']]))->source('ملف تشغيل العقار الأول', route('operations.property', ['property' => $top['id'], 'period' => 'year']));
        if ($list->count() < 2) $a->caveat('يوجد عقار واحد فقط بقيود في الفترة؛ الترتيب غير ذي معنى.');
        return $a;
    }

    public function accountBalances(): Answer
    {
        if ($no = $this->financeOnly('account_balances')) return $no;
        if ($this->s->restricted()) return Answer::make('أرصدة الصناديق والبنوك على مستوى الشركة، وصلاحيتك محصورة بعقارات محددة؛ لذلك لا تُعرض لك.', 'finance_access');
        $c = $this->s->companyId();
        $sums = DB::table('ledger_entries')->where('company_id', $c)->selectRaw("financial_account_id, SUM(CASE WHEN direction='in' THEN amount ELSE -amount END) AS net")->groupBy('financial_account_id');
        $accounts = FinancialAccount::where('financial_accounts.company_id', $c)->leftJoinSub($sums, 's', 's.financial_account_id', '=', 'financial_accounts.id')
            ->orderBy('type')->orderBy('name')->limit(30)->get(['financial_accounts.id', 'name', 'type', 'is_active', 'opening_balance', DB::raw('COALESCE(s.net,0) AS net')]);
        if ($accounts->isEmpty()) return Answer::make('لا توجد حسابات صندوق أو بنك مسجلة.', 'account_balances');
        $total = $accounts->sum(fn ($a) => (float) $a->opening_balance + (float) $a->net);
        return Answer::make('مجموع أرصدة الصناديق والبنوك حتى اليوم: '.$this->money($total).' في '.$accounts->count().' حساباً.', 'account_balances')->title('أرصدة الحسابات')
            ->table(['الحساب', 'النوع', 'الرصيد'], $accounts->map(fn ($a) => [$a->name.($a->is_active ? '' : ' (موقوف)'), $a->type === 'cash' ? 'صندوق' : 'بنك', $this->money((float) $a->opening_balance + (float) $a->net)])->all())
            ->method('الرصيد = الرصيد الافتتاحي + الوارد − الصادر لكل قيود الحساب. التحويل بين صندوق وبنك ينقل الرصيد ولا يُعد إيراداً.')
            ->caveat('الرصيد يشمل أموال التأمين وأمانات الملاك المحفوظة في الحساب — ليست كلها ملكاً للشركة.')
            ->source('الحركات المالية', route('finance.index'));
    }

    public function commissions(array $e): Answer
    {
        if ($no = $this->financeOnly('commissions_due')) return $no;
        $c = $this->s->companyId();
        $paid = DB::table('vouchers')->where('company_id', $c)->where('voucher_type', 'receipt')->where('status', 'posted')->whereNotNull('brokerage_commission_id')
            ->selectRaw('brokerage_commission_id, SUM(amount) AS paid')->groupBy('brokerage_commission_id');
        $q = $this->located(BrokerageCommission::where('brokerage_commissions.company_id', $c), $e, 'brokerage_commissions.property_id', 'brokerage_commissions.unit_id')
            ->whereIn('brokerage_commissions.status', ['due', 'partial'])->leftJoinSub($paid, 'p', 'p.brokerage_commission_id', '=', 'brokerage_commissions.id');
        $rem = '(brokerage_commissions.amount - COALESCE(p.paid,0))';
        $tot = (clone $q)->selectRaw("COUNT(*) AS n, SUM(CASE WHEN $rem > 0 THEN $rem ELSE 0 END) AS remaining, COUNT(CASE WHEN brokerage_commissions.due_on < ? THEN 1 END) AS late", [today()->toDateString()])->first();
        $url = route('commissions.index', ['status' => 'open'] + $this->loc($e));
        if (!(int) $tot->n) return Answer::make('لا توجد عمولات سعي غير محصلة في '.$this->where($e).'.', 'commissions_due')->source('العمولات', $url);
        $rows = (clone $q)->orderBy('brokerage_commissions.due_on')->limit(10)->get(['brokerage_commissions.number', 'payer_name', 'amount', 'due_on', DB::raw("$rem AS remaining")]);
        return Answer::make('عمولات السعي غير المحصلة في '.$this->where($e).': '.$tot->n.' بإجمالي متبقٍ '.$this->money($tot->remaining).'، منها '.$tot->late.' تجاوزت تاريخ الاستحقاق.', 'commissions_due')->title('عمولات غير محصلة')
            ->table(['الرقم', 'الطرف', 'المستحق', 'المتبقي', 'الاستحقاق'], $rows->map(fn ($r) => [$r->number, $r->payer_name, $this->money($r->amount), $this->money($r->remaining), $r->due_on?->format('Y-m-d')])->all(), (int) $tot->n)
            ->method('المتبقي = مبلغ العمولة − سندات قبض السعي المرحّلة المرتبطة بها. العمولة منفصلة عن الإيجار.')
            ->source('العمولات غير المسددة', $url)->details($url);
    }

    public function deposits(array $e, bool $refundable): Answer
    {
        if ($no = $this->financeOnly('deposits')) return $no;
        $c = $this->s->companyId();
        $v = fn ($type) => DB::table('vouchers')->where('company_id', $c)->where('voucher_type', $type)->where('status', 'posted')->whereNotNull('security_deposit_id')->selectRaw('security_deposit_id, SUM(amount) AS s')->groupBy('security_deposit_id');
        $ded = DB::table('deposit_deductions')->where('company_id', $c)->where('status', 'approved')->selectRaw('security_deposit_id, SUM(amount) AS s')->groupBy('security_deposit_id');
        $q = $this->located(SecurityDeposit::where('security_deposits.company_id', $c), $e, 'security_deposits.property_id', 'security_deposits.unit_id')
            ->where('security_deposits.holder', 'company')->whereIn('security_deposits.status', ['held', 'partially_refunded'])
            ->leftJoinSub($v('receipt'), 'r', 'r.security_deposit_id', '=', 'security_deposits.id')->leftJoinSub($v('disbursement'), 'd', 'd.security_deposit_id', '=', 'security_deposits.id')
            ->leftJoinSub($ded, 'x', 'x.security_deposit_id', '=', 'security_deposits.id')->leftJoin('leases', 'leases.id', '=', 'security_deposits.lease_id');
        if ($refundable) $q->where(fn ($w) => $w->whereIn('leases.status', ['ended', 'cancelled'])->orWhereDate('leases.ends_on', '<', today()->toDateString())->orWhereDate('security_deposits.refundable_on', '<=', today()->toDateString()));
        $held = '(COALESCE(r.s,0) - COALESCE(d.s,0) - COALESCE(x.s,0))';
        $tot = (clone $q)->selectRaw("COUNT(*) AS n, SUM(CASE WHEN $held > 0 THEN $held ELSE 0 END) AS held")->first();
        $url = route('deposits.index', ['status' => $refundable ? 'needs_settlement' : 'open'] + $this->loc($e));
        $label = $refundable ? 'التأمينات المستحقة للرد أو التسوية (عقد منتهٍ أو حلّ موعد ردها)' : 'التأمينات المحفوظة لدى الشركة';
        if (!(int) $tot->n) return Answer::make('لا توجد '.$label.' في '.$this->where($e).'.', $refundable ? 'deposits_refundable' : 'deposits_held')->source('التأمينات', $url);
        $rows = (clone $q)->orderBy('security_deposits.id')->limit(10)->get(['security_deposits.number', 'security_deposits.payer_name', 'leases.contract_number', 'leases.ends_on', DB::raw("$held AS held")]);
        return Answer::make($label.' في '.$this->where($e).': '.$tot->n.' بإجمالي رصيد محفوظ '.$this->money($tot->held).'.', $refundable ? 'deposits_refundable' : 'deposits_held')->title($label)
            ->table(['الرقم', 'الطرف', 'العقد', 'نهاية العقد', 'الرصيد المحفوظ'], $rows->map(fn ($r) => [$r->number, $r->payer_name, $r->contract_number ?? '—', $r->ends_on ?? '—', $this->money($r->held)])->all(), (int) $tot->n)
            ->method('الرصيد = التأمين المقبوض بسندات مرحّلة − المردود − الخصومات المعتمدة. التأمين التزام قابل للاسترداد وليس إيراداً.')
            ->caveat('الرد أو الخصم يحتاج مستنداً وقراراً معتمداً؛ لا يجري المساعد أي تسوية.')->source('التأمينات بنفس الفلتر', $url)->details($url);
    }

    public function pendingVouchers(array $e): Answer
    {
        if ($no = $this->financeOnly('pending_vouchers')) return $no;
        $q = $this->located(Voucher::where('company_id', $this->s->companyId())->where('status', 'pending_approval'), $e);
        $n = (clone $q)->count(); $sum = (float) (clone $q)->sum('amount');
        $rows = (clone $q)->orderBy('created_at')->limit(10)->get();
        $url = route('vouchers.index', ['status' => 'pending_approval'] + $this->loc($e));
        return Answer::make($n ? 'سندات بانتظار الاعتماد: '.$n.' بقيمة '.$this->money($sum).'، ولا تؤثر في الأرصدة قبل اعتمادها.' : 'لا توجد سندات بانتظار الاعتماد.', 'pending_vouchers')
            ->table(['الرقم', 'النوع', 'الطرف', 'المبلغ', 'أُنشئ'], $rows->map(fn ($v) => [$v->number, $v->kindLabel(), $v->party_name, $this->money($v->amount), $v->created_at?->format('Y-m-d')])->all(), $n)
            ->source('السندات بانتظار الاعتماد', $url)->details($url);
    }
}
