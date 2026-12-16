<?php
declare(strict_types=1);

namespace LineMessaging\Builder;

use InvalidArgumentException;
use LogicException;

/**
 * Fluent builder for LINE Flex Message bubbles and carousels.
 *
 * Two kinds of methods:
 *  - component factories (`text()`, `button()`, `box()` ...) return a plain array that you can nest
 *    inside headers, footers and boxes;
 *  - `add*()` methods append to the *current* (most recently added) bubble and return `$this`.
 *
 * This class has no CakePHP dependency and can be unit-tested on its own.
 */
class FlexBuilder
{
    /**
     * @var array<int, array<string, mixed>>
     */
    protected array $bubbles = [];

    /**
     * @var array<string, mixed>
     */
    protected array $config = [
        'headerColor' => '#F2F0EC',
        'headerPaddingTop' => '12px',
        'headerPaddingBottom' => '12px',
        'headerPaddingAll' => '16px',
        'bodyTextColor' => '#000000',
        'bodyTextSize' => 'md',
        'bodyTextWeight' => 'regular',
        'bodyTextAlign' => 'start',
        'bodyTextWrap' => true,
        'bodyTextDecoration' => 'none', // none, underline, line-through
        'boxSpacing' => 'md',
        'labelColor' => '#555555',
        'valueColor' => '#111111',
        'tableHeaderColor' => '#999999',
        'tableStripeColor' => '#F6F6F6',
        'footerPaddingTop' => '0px',
        'footerPaddingBottom' => '12px',
        'footerPaddingAll' => '12px',
        'imageSize' => 'full',
        'imageAspectRatio' => '20:13',
        'imageAspectMode' => 'fit',
        'bubbleSize' => 'deca', // nano, micro, deca, hecto, kilo, mega, giga
        'colorSchemes' => [
            'error' => ['headerColor' => '#842029', 'headerTextColor' => '#ffffff', 'bodyTextColor' => '#000000'],
            'warning' => ['headerColor' => '#997404', 'headerTextColor' => '#ffffff', 'bodyTextColor' => '#000000'],
            'info' => ['headerColor' => '#084298', 'headerTextColor' => '#ffffff', 'bodyTextColor' => '#000000'],
            'success' => ['headerColor' => '#0f5132', 'headerTextColor' => '#ffffff', 'bodyTextColor' => '#000000'],
            'attention' => ['headerColor' => '#D92662', 'headerTextColor' => '#ffffff', 'bodyTextColor' => '#000000'],
            'basic' => ['headerColor' => '#A0ACC7', 'headerTextColor' => '#000000', 'bodyTextColor' => '#000000'],
        ],
    ];

    /**
     * @param array<string, mixed> $config Overrides for the defaults above (merged recursively, so you can
     *   override a single colour scheme without losing the others).
     */
    public function __construct(array $config = [])
    {
        $this->config = array_replace_recursive($this->config, $config);
    }

    // ------------------------------------------------------------------
    // Component factories (return arrays)
    // ------------------------------------------------------------------

    /**
     * Create a text component.
     *
     * @return array<string, mixed>
     */
    public function text(
        string $text,
        ?string $size = null,
        ?string $color = null,
        ?string $weight = null,
        ?string $align = null,
        ?bool $wrap = null,
        ?string $decoration = null,
    ): array {
        $component = [
            'type' => 'text',
            'text' => $text,
            'size' => $size ?? $this->config['bodyTextSize'],
            'color' => $color ?? $this->config['bodyTextColor'],
            'weight' => $weight ?? $this->config['bodyTextWeight'],
            'align' => $align ?? $this->config['bodyTextAlign'],
            'wrap' => $wrap ?? $this->config['bodyTextWrap'],
        ];

        $decoration ??= $this->config['bodyTextDecoration'];
        if ($decoration !== 'none') {
            $component['decoration'] = $decoration;
        }

        return $component;
    }

    /**
     * Create a text component that opens a URL when tapped.
     *
     * @return array<string, mixed>
     */
    public function linkText(
        string $text,
        string $url,
        ?string $size = null,
        ?string $color = null,
        ?string $weight = null,
        ?string $align = null,
        ?bool $wrap = null,
    ): array {
        $component = $this->text($text, $size, $color, $weight, $align, $wrap);
        $component['action'] = ['type' => 'uri', 'label' => self::label($text), 'uri' => $url];

        return $component;
    }

    /**
     * Create a button from any LINE action object (uri, postback, message ...).
     *
     * @param array<string, mixed> $action
     * @return array<string, mixed>
     */
    public function button(array $action, string $style = 'primary', ?string $color = null): array
    {
        return [
            'type' => 'button',
            'style' => $style,
            'color' => $color,
            'action' => $action,
        ];
    }

    /**
     * Create a button that opens a URL.
     *
     * @return array<string, mixed>
     */
    public function uriButton(string $label, string $uri, string $style = 'primary', ?string $color = null): array
    {
        return $this->button(['type' => 'uri', 'label' => self::label($label), 'uri' => $uri], $style, $color);
    }

    /**
     * Create an image component.
     *
     * @param array<string, mixed>|null $action
     * @return array<string, mixed>
     */
    public function image(
        string $url,
        ?string $size = null,
        ?string $aspectRatio = null,
        ?string $aspectMode = null,
        ?array $action = null,
    ): array {
        return [
            'type' => 'image',
            'url' => $url,
            'size' => $size ?? $this->config['imageSize'],
            'aspectRatio' => $aspectRatio ?? $this->config['imageAspectRatio'],
            'aspectMode' => $aspectMode ?? $this->config['imageAspectMode'],
            'action' => $action,
        ];
    }

    /**
     * Create a box component. Empty entries in `$contents` are dropped.
     *
     * @param array<int, array<string, mixed>|null> $contents
     * @param array<string, mixed>|null $action
     * @return array<string, mixed>
     */
    public function box(
        array $contents,
        string $layout = 'vertical',
        ?string $spacing = null,
        ?string $margin = null,
        ?array $action = null,
    ): array {
        return [
            'type' => 'box',
            'layout' => $layout,
            'contents' => array_values(array_filter($contents)),
            'spacing' => $spacing ?? $this->config['boxSpacing'],
            'margin' => $margin,
            'action' => $action,
        ];
    }

    /**
     * Create a separator component.
     *
     * @return array<string, mixed>
     */
    public function separator(?string $margin = null): array
    {
        return ['type' => 'separator', 'margin' => $margin];
    }

    /**
     * Create a row with a label on the left and a value on the right (invoice / detail lines).
     *
     * @return array<string, mixed>
     */
    public function keyValue(
        string $label,
        string $value,
        ?string $labelColor = null,
        ?string $valueColor = null,
        ?string $size = 'sm',
        ?string $valueWeight = null,
    ): array {
        return $this->box([
            $this->text($label, $size, $labelColor ?? $this->config['labelColor'], 'regular', 'start'),
            $this->text($value === '' ? '-' : $value, $size, $valueColor ?? $this->config['valueColor'], $valueWeight ?? 'regular', 'end'),
        ], 'horizontal');
    }

    /**
     * Create a table: an optional header row (from the column labels) and one row per entry.
     *
     * Columns are `['label' => 'Stock', 'flex' => 2, 'align' => 'end']` (all keys optional; `flex` is the
     * relative width, default 1). A row is a list of cells in column order. A cell is a string/number, or an
     * array with `text` and optional `color`, `weight`, `size` and `align` for highlighting single cells.
     * Empty cells show as `-`. The header is left out when no column has a label.
     *
     * @param array<int, array{label?: string, flex?: int, align?: string}> $columns
     * @param array<int, array<int, string|int|float|array<string, mixed>|null>> $rows
     * @return array<string, mixed>
     */
    public function table(array $columns, array $rows, bool $zebra = true, ?string $size = 'sm'): array
    {
        $columns = array_values($columns);
        $contents = [];

        $hasLabels = array_filter(array_column($columns, 'label'), static fn ($label): bool => $label !== null && $label !== '') !== [];
        if ($hasLabels) {
            $header = [];
            foreach ($columns as $column) {
                $label = (string)($column['label'] ?? '');
                $header[] = $this->tableCell($column, $label === '' ? ' ' : $label, 'xs', $this->config['tableHeaderColor'], 'bold');
            }
            $contents[] = $this->tableRow($header);
            $contents[] = $this->separator('xs');
        }

        foreach (array_values($rows) as $i => $row) {
            $row = array_values($row);
            $cells = [];
            foreach ($columns as $c => $column) {
                $cell = $row[$c] ?? '';
                $cell = is_array($cell) ? $cell : ['text' => (string)$cell];
                $text = (string)($cell['text'] ?? '');
                $cells[] = $this->tableCell(
                    $column,
                    $text === '' ? '-' : $text,
                    $cell['size'] ?? $size,
                    $cell['color'] ?? $this->config['valueColor'],
                    $cell['weight'] ?? 'regular',
                    $cell['align'] ?? null,
                );
            }
            $contents[] = $this->tableRow($cells, $zebra && $i % 2 === 1);
        }

        return ['type' => 'box', 'layout' => 'vertical', 'contents' => $contents];
    }

    /**
     * @deprecated Use text(). Kept so existing templates keep working.
     * @param mixed ...$args
     * @return array<string, mixed>
     */
    public function addText(mixed ...$args): array
    {
        return $this->text(...$args);
    }

    /**
     * @deprecated Use linkText(). Kept so existing templates keep working.
     * @param mixed ...$args
     * @return array<string, mixed>
     */
    public function addLinkText(mixed ...$args): array
    {
        return $this->linkText(...$args);
    }

    // ------------------------------------------------------------------
    // Fluent methods (modify the current bubble)
    // ------------------------------------------------------------------

    /**
     * Start a new bubble. All following add*() calls apply to it.
     */
    public function addBubble(?string $size = null): static
    {
        $this->bubbles[] = [
            'type' => 'bubble',
            'size' => $size ?? $this->config['bubbleSize'],
            'body' => ['type' => 'box', 'layout' => 'vertical', 'contents' => []],
        ];

        return $this;
    }

    /**
     * Set the header of the current bubble.
     *
     * @param array<int, array<string, mixed>> $headerContents
     */
    public function addHeader(
        array $headerContents,
        ?string $backgroundColor = null,
        ?string $paddingTop = null,
        ?string $paddingBottom = null,
        ?string $paddingAll = null,
    ): static {
        $bubble = &$this->bubble();
        $bubble['header'] = [
            'type' => 'box',
            'layout' => 'vertical',
            'contents' => array_values($headerContents),
            'backgroundColor' => $backgroundColor ?? $this->config['headerColor'],
            'paddingTop' => $paddingTop ?? $this->config['headerPaddingTop'],
            'paddingBottom' => $paddingBottom ?? $this->config['headerPaddingBottom'],
            'paddingAll' => $paddingAll ?? $this->config['headerPaddingAll'],
        ];

        return $this;
    }

    /**
     * Set the footer of the current bubble.
     *
     * @param array<int, array<string, mixed>> $footerContents
     */
    public function addFooter(
        array $footerContents,
        ?string $paddingTop = null,
        ?string $paddingBottom = null,
        ?string $paddingAll = null,
    ): static {
        $bubble = &$this->bubble();
        $bubble['footer'] = [
            'type' => 'box',
            'layout' => 'vertical',
            'contents' => array_values($footerContents),
            'paddingTop' => $paddingTop ?? $this->config['footerPaddingTop'],
            'paddingBottom' => $paddingBottom ?? $this->config['footerPaddingBottom'],
            'paddingAll' => $paddingAll ?? $this->config['footerPaddingAll'],
        ];

        return $this;
    }

    /**
     * Append any component to the body of the current bubble.
     *
     * @param array<string, mixed> $component
     */
    public function addBody(array $component): static
    {
        $this->append('body', $component);

        return $this;
    }

    /**
     * Append a text component to the body. Empty strings are skipped (the string "0" is not).
     */
    public function addBodyText(
        string $text,
        ?string $size = null,
        ?string $color = null,
        ?string $weight = null,
        ?string $align = null,
        ?bool $wrap = null,
        ?string $decoration = null,
    ): static {
        if ($text === '') {
            return $this;
        }

        return $this->addBody($this->text($text, $size, $color, $weight, $align, $wrap, $decoration));
    }

    /**
     * Append a box to the body.
     *
     * @param array<int, array<string, mixed>|null> $contents
     * @param array<string, mixed>|null $action
     */
    public function addBox(
        array $contents,
        string $layout = 'vertical',
        ?string $spacing = null,
        ?string $margin = null,
        ?array $action = null,
    ): static {
        return $this->addBody($this->box($contents, $layout, $spacing, $margin, $action));
    }

    public function addSeparator(?string $margin = null): static
    {
        return $this->addBody($this->separator($margin));
    }

    /**
     * @param array<string, mixed>|null $action
     */
    public function addImageToHeader(
        string $url,
        ?string $size = null,
        ?string $aspectRatio = null,
        ?string $aspectMode = null,
        ?array $action = null,
    ): static {
        $this->append('header', $this->image($url, $size, $aspectRatio, $aspectMode, $action));

        return $this;
    }

    /**
     * @param array<string, mixed>|null $action
     */
    public function addImageToBody(
        string $url,
        ?string $size = null,
        ?string $aspectRatio = null,
        ?string $aspectMode = null,
        ?array $action = null,
    ): static {
        $this->append('body', $this->image($url, $size, $aspectRatio, $aspectMode, $action));

        return $this;
    }

    /**
     * @param array<string, mixed>|null $action
     */
    public function addImageToFooter(
        string $url,
        ?string $size = null,
        ?string $aspectRatio = null,
        ?string $aspectMode = null,
        ?array $action = null,
    ): static {
        $this->append('footer', $this->image($url, $size, $aspectRatio, $aspectMode, $action));

        return $this;
    }

    public function addHeroImage(
        string $url,
        ?string $size = null,
        ?string $aspectRatio = null,
        ?string $aspectMode = null,
    ): static {
        $bubble = &$this->bubble();
        $bubble['hero'] = $this->image($url, $size, $aspectRatio, $aspectMode);

        return $this;
    }

    /**
     * Apply a named colour scheme to the current bubble.
     *
     * Header background and header text colours are always replaced. Body text is only recoloured when
     * it still has the default colour, so colours you set explicitly are left alone.
     *
     * @throws \InvalidArgumentException When the scheme does not exist.
     */
    public function applyColorScheme(string $scheme): static
    {
        $colors = $this->scheme($scheme);
        $bubble = &$this->bubble();

        if (isset($bubble['header'])) {
            if (isset($colors['headerColor'])) {
                $bubble['header']['backgroundColor'] = $colors['headerColor'];
            }
            if (isset($colors['headerTextColor'])) {
                foreach ($bubble['header']['contents'] as $i => $component) {
                    if (($component['type'] ?? null) === 'text') {
                        $bubble['header']['contents'][$i]['color'] = $colors['headerTextColor'];
                    }
                }
            }
        }

        if (isset($colors['bodyTextColor'])) {
            foreach ($bubble['body']['contents'] as $i => $component) {
                if (
                    ($component['type'] ?? null) === 'text'
                    && ($component['color'] ?? null) === $this->config['bodyTextColor']
                ) {
                    $bubble['body']['contents'][$i]['color'] = $colors['bodyTextColor'];
                }
            }
        }

        return $this;
    }

    // ------------------------------------------------------------------
    // Layout helpers for common patterns
    // ------------------------------------------------------------------

    /**
     * Header with a title, an optional subtitle and an optional colour scheme in one call.
     *
     * Unlike applyColorScheme(), this only styles the header, so call it before or after adding the body.
     *
     * @param string|null $scheme Name of a colour scheme (error, warning, info, success, attention, basic ...).
     * @throws \InvalidArgumentException When the scheme does not exist.
     */
    public function addTitleCard(string $title, ?string $subtitle = null, ?string $scheme = null): static
    {
        $colors = $scheme === null ? [] : $this->scheme($scheme);
        $textColor = $colors['headerTextColor'] ?? null;

        $contents = [$this->text($title, 'lg', $textColor, 'bold')];
        if ($subtitle !== null && $subtitle !== '') {
            $contents[] = $this->text($subtitle, 'xs', $textColor);
        }

        return $this->addHeader($contents, $colors['headerColor'] ?? null);
    }

    /**
     * Append one label/value row to the body.
     */
    public function addKeyValue(
        string $label,
        string $value,
        ?string $labelColor = null,
        ?string $valueColor = null,
        ?string $size = 'sm',
        ?string $valueWeight = null,
    ): static {
        return $this->addBody($this->keyValue($label, $value, $labelColor, $valueColor, $size, $valueWeight));
    }

    /**
     * Append several label/value rows to the body. Rows with a null value are skipped.
     *
     * Accepts `['Label' => 'Value']` or a list of `[label, value]` pairs (useful for repeated labels).
     *
     * @param array<array-key, string|int|float|array{0: string, 1: string|int|float|null}|null> $rows
     */
    public function addKeyValues(array $rows): static
    {
        foreach ($rows as $key => $row) {
            [$label, $value] = is_array($row) ? [(string)$row[0], $row[1] ?? null] : [(string)$key, $row];
            if ($value === null) {
                continue;
            }
            $this->addKeyValue($label, (string)$value);
        }

        return $this;
    }

    /**
     * Append a table to the body. See table() for the column and row format.
     *
     * @param array<int, array{label?: string, flex?: int, align?: string}> $columns
     * @param array<int, array<int, string|int|float|array<string, mixed>|null>> $rows
     */
    public function addTable(array $columns, array $rows, bool $zebra = true, ?string $size = 'sm', ?string $margin = 'lg'): static
    {
        $table = $this->table($columns, $rows, $zebra, $size);
        $table['margin'] = $margin;

        return $this->addBody($table);
    }

    /**
     * Append buttons to the footer (stacked vertically). Can be called repeatedly.
     *
     * Each entry is one of:
     *  - `['label' => 'Open', 'uri' => 'https://...', 'style' => 'primary', 'color' => '#...']`
     *    (style defaults to primary for the first button and secondary for the rest);
     *  - `['label' => ..., 'action' => [...]]` for postback/message actions;
     *  - a ready-made button component, e.g. from button() or uriButton().
     *
     * @param array<int, array<string, mixed>> $buttons
     */
    public function addButtons(array $buttons): static
    {
        $first = !isset($this->bubble()['footer']['contents']) || $this->bubble()['footer']['contents'] === [];

        foreach (array_values($buttons) as $i => $button) {
            if (($button['type'] ?? null) !== 'button') {
                $style = $button['style'] ?? (($first && $i === 0) ? 'primary' : 'secondary');
                $button = isset($button['action'])
                    ? $this->button($button['action'], $style, $button['color'] ?? null)
                    : $this->uriButton((string)($button['label'] ?? ''), (string)($button['uri'] ?? ''), $style, $button['color'] ?? null);
            }
            $this->append('footer', $button);
        }

        $bubble = &$this->bubble();
        $bubble['footer']['spacing'] ??= 'sm';

        return $this;
    }

    /**
     * Append a coloured callout line to the body, e.g. "FYI only, no action needed".
     *
     * @throws \InvalidArgumentException When the scheme does not exist.
     */
    public function addNotice(string $text, string $scheme = 'warning'): static
    {
        $colors = $this->scheme($scheme);

        return $this->addBody([
            'type' => 'box',
            'layout' => 'vertical',
            'margin' => 'md',
            'paddingAll' => '10px',
            'cornerRadius' => 'md',
            'backgroundColor' => $colors['headerColor'] ?? null,
            'contents' => [$this->text($text, 'sm', $colors['headerTextColor'] ?? null, 'bold')],
        ]);
    }

    // ------------------------------------------------------------------
    // Output
    // ------------------------------------------------------------------

    public function count(): int
    {
        return count($this->bubbles);
    }

    /**
     * The most recently added bubble.
     *
     * @return array<string, mixed>
     */
    public function getBubble(): array
    {
        return self::clean($this->bubble());
    }

    /**
     * All bubbles wrapped in a carousel.
     *
     * @return array<string, mixed>
     */
    public function getCarousel(): array
    {
        return self::clean(['type' => 'carousel', 'contents' => $this->bubbles]);
    }

    /**
     * A single bubble when there is exactly one, otherwise a carousel.
     *
     * @return array<string, mixed>
     * @throws \LogicException When no bubble was added.
     */
    public function build(): array
    {
        $this->bubble(); // throws when empty

        return count($this->bubbles) === 1 ? $this->getBubble() : $this->getCarousel();
    }

    /**
     * JSON for `build()`, ready to `echo` from a message template.
     */
    public function toJson(): string
    {
        return json_encode($this->build(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    // ------------------------------------------------------------------
    // Internals
    // ------------------------------------------------------------------

    /**
     * Reference to the current bubble.
     *
     * @return array<string, mixed>
     */
    protected function &bubble(): array
    {
        $key = array_key_last($this->bubbles);
        if ($key === null) {
            throw new LogicException('Call addBubble() before adding content.');
        }

        return $this->bubbles[$key];
    }

    /**
     * @param 'header'|'body'|'footer' $section
     * @param array<string, mixed> $component
     */
    protected function append(string $section, array $component): void
    {
        $bubble = &$this->bubble();

        if (!isset($bubble[$section])) {
            $bubble[$section] = match ($section) {
                'header' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [],
                    'backgroundColor' => $this->config['headerColor'],
                    'paddingTop' => $this->config['headerPaddingTop'],
                    'paddingBottom' => $this->config['headerPaddingBottom'],
                    'paddingAll' => $this->config['headerPaddingAll'],
                ],
                'footer' => [
                    'type' => 'box',
                    'layout' => 'vertical',
                    'contents' => [],
                    'paddingTop' => $this->config['footerPaddingTop'],
                    'paddingBottom' => $this->config['footerPaddingBottom'],
                    'paddingAll' => $this->config['footerPaddingAll'],
                ],
                default => ['type' => 'box', 'layout' => 'vertical', 'contents' => []],
            };
        }

        $bubble[$section]['contents'][] = $component;
    }

    /**
     * @param array<string, mixed> $column
     * @return array<string, mixed>
     */
    protected function tableCell(array $column, string $text, ?string $size, ?string $color, ?string $weight, ?string $align = null): array
    {
        $component = $this->text($text, $size, $color, $weight, $align ?? ($column['align'] ?? 'start'));
        $component['flex'] = (int)($column['flex'] ?? 1);

        return $component;
    }

    /**
     * @param array<int, array<string, mixed>> $cells
     * @return array<string, mixed>
     */
    protected function tableRow(array $cells, bool $striped = false): array
    {
        $row = [
            'type' => 'box',
            'layout' => 'horizontal',
            'spacing' => 'sm',
            'paddingAll' => '4px',
            'cornerRadius' => 'sm',
            'contents' => $cells,
        ];
        if ($striped) {
            $row['backgroundColor'] = $this->config['tableStripeColor'];
        }

        return $row;
    }

    /**
     * @return array<string, string>
     * @throws \InvalidArgumentException When the scheme does not exist.
     */
    protected function scheme(string $scheme): array
    {
        if (!isset($this->config['colorSchemes'][$scheme])) {
            throw new InvalidArgumentException(sprintf(
                'Unknown colour scheme "%s". Available: %s',
                $scheme,
                implode(', ', array_keys($this->config['colorSchemes'])),
            ));
        }

        return $this->config['colorSchemes'][$scheme];
    }

    /**
     * LINE action labels are limited to 40 characters.
     */
    protected static function label(string $text): string
    {
        return mb_substr($text, 0, 40);
    }

    /**
     * Recursively drop null values: LINE rejects `"action": null` and similar.
     *
     * @param array<array-key, mixed> $data
     * @return array<array-key, mixed>
     */
    protected static function clean(array $data): array
    {
        $isList = array_is_list($data);
        $out = [];
        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            $out[$key] = is_array($value) ? self::clean($value) : $value;
        }

        return $isList ? array_values($out) : $out;
    }
}
