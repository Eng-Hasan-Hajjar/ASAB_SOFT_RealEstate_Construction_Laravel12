<?php
namespace App\Services\Assistant;

/**
 * Structured, verifiable answer. `answer` stays a plain-text summary (backward compatible with V7–V13
 * clients); the rest lets the UI show period, method, sources and a small table. Nothing here is HTML.
 */
final class Answer
{
    public array $table = [];
    public array $sources = [];
    public array $caveats = [];
    public array $filters = [];
    public array $suggestions = [];
    public ?string $period = null;
    public ?string $method = null;
    public ?string $detailsUrl = null;
    public ?string $title = null;
    public array $entities = [];

    public function __construct(public string $text, public string $intent, public float $confidence = 1.0) {}

    public static function make(string $text, string $intent, float $confidence = 1.0): self { return new self($text, $intent, $confidence); }

    public function period(?array $p): self { $this->period = $p['label'] ?? null; if ($p) $this->entities['period'] = $p; return $this; }
    public function method(string $m): self { $this->method = $m; return $this; }
    public function title(string $t): self { $this->title = $t; return $this; }
    public function source(string $label, string $url): self { if (count($this->sources) < 6) $this->sources[] = ['label' => $label, 'url' => $url]; return $this; }
    public function details(string $url): self { $this->detailsUrl = $url; return $this; }
    public function caveat(string $c): self { $this->caveats[] = $c; return $this; }
    public function filter(string $label, string $value): self { $this->filters[] = ['label' => $label, 'value' => $value]; return $this; }
    public function suggest(string ...$q): self { foreach ($q as $x) if (count($this->suggestions) < 4) $this->suggestions[] = $x; return $this; }
    public function remember(array $entities): self { $this->entities = $entities + $this->entities; return $this; }

    /** @param string[] $columns @param array<int,array<int,string|int|float|null>> $rows */
    public function table(array $columns, array $rows, ?int $total = null): self
    {
        $this->table = ['columns' => $columns, 'rows' => array_slice(array_values($rows), 0, 10), 'total' => $total ?? count($rows)];
        return $this;
    }

    public function toArray(string $currency): array
    {
        $text = $this->text;
        $meta = [];
        if ($this->period) $meta[] = 'الفترة: '.$this->period;
        if ($this->method) $meta[] = 'طريقة الحساب: '.$this->method;
        foreach ($this->caveats as $c) $meta[] = 'ملاحظة: '.$c;
        if ($meta) $text .= "\n\n".implode("\n", $meta);
        return [
            'answer' => $text, 'intent' => $this->intent, 'confidence' => round($this->confidence, 3),
            'title' => $this->title, 'summary' => $this->text, 'table' => $this->table ?: null,
            'sources' => $this->sources, 'details_url' => $this->detailsUrl,
            'meta' => ['period' => $this->period, 'method' => $this->method, 'filters' => $this->filters, 'caveats' => $this->caveats,
                'currency' => $currency, 'generated_at' => now()->format('Y-m-d H:i:s'), 'source' => 'بيانات الشركة داخل المنصة (قراءة فقط)'],
            'suggestions' => $this->suggestions,
        ];
    }
}
