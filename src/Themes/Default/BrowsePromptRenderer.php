<?php

namespace Laravel\Prompts\Themes\Default;

use Laravel\Prompts\BrowsePrompt;
use Laravel\Prompts\Themes\Contracts\Scrolling;

class BrowsePromptRenderer extends Renderer implements Scrolling
{
    use Concerns\DrawsBoxes;

    /**
     * Render the browse prompt.
     */
    public function __invoke(BrowsePrompt $prompt): string
    {
        $maxWidth = $prompt->terminal()->cols() - 6;

        return match ($prompt->state) {
            'submit' => $this
                ->box(
                    $this->dim($this->truncate($prompt->label, $maxWidth)),
                    $this->truncate($prompt->label(), $maxWidth),
                ),

            'cancel' => $this
                ->box(
                    $this->truncate($prompt->label, $maxWidth),
                    $this->renderTable($prompt, cancelled: true),
                    color: 'red',
                )
                ->error($prompt->cancelMessage),

            'error' => $this
                ->box(
                    $this->truncate($prompt->label, $maxWidth),
                    $this->renderTable($prompt),
                    color: 'yellow',
                )
                ->warning($this->truncate($prompt->error, $prompt->terminal()->cols() - 5)),

            default => $this
                ->box(
                    $this->cyan($this->truncate($prompt->label, $maxWidth)),
                    $this->renderTable($prompt),
                    info: $this->getPageInfo($prompt),
                )
                ->when(
                    $prompt->hint,
                    fn () => $this->hint($prompt->hint),
                    fn () => $this->newLine()
                ),
        };
    }

    /**
     * Render the table with headers and rows.
     */
    protected function renderTable(BrowsePrompt $prompt, bool $cancelled = false): string
    {
        $maxWidth = $prompt->terminal()->cols() - 10;
        $columnWidths = $this->calculateColumnWidths($prompt, $maxWidth);

        $lines = [];

        // Render headers if present
        if (count($prompt->headers) > 0) {
            $headerLine = $this->renderRow($prompt->headers, $columnWidths, $maxWidth);

            $lines[] = $this->dim("  {$headerLine}");
            $lines[] = $this->dim('  '.str_repeat('─', min($maxWidth - 2, array_sum($columnWidths) + count($columnWidths) * 3 - 1)));
        }

        // Render visible rows
        foreach ($prompt->visible() as $index => $row) {
            $rowData = $this->normalizeRow($row, count($prompt->headers) ?: null);
            $rowLine = $this->renderRow($rowData, $columnWidths, $maxWidth);

            if ($cancelled) {
                $lines[] = $this->dim($prompt->highlighted === $index
                    ? "› {$this->strikethrough($rowLine)}"
                    : "  {$this->strikethrough($rowLine)}"
                );
            } else {
                $lines[] = $prompt->highlighted === $index
                    ? "{$this->cyan('›')} {$rowLine}"
                    : "  {$this->dim($rowLine)}";
            }
        }

        return implode(PHP_EOL, $lines);
    }

    /**
     * Render a single row.
     *
     * @param  array<int, mixed>  $row
     * @param  array<int, int>  $columnWidths
     */
    protected function renderRow(array $row, array $columnWidths, int $maxWidth): string
    {
        $cells = [];

        foreach ($row as $index => $cell) {
            $width = $columnWidths[$index] ?? 10;
            $cellValue = $this->truncate((string) $cell, $width);
            $cells[] = $this->pad($cellValue, $width);
        }

        return $this->truncate(implode(' │ ', $cells), $maxWidth);
    }

    /**
     * Calculate column widths based on content.
     *
     * @return array<int, int>
     */
    protected function calculateColumnWidths(BrowsePrompt $prompt, int $maxWidth): array
    {
        $visible = $prompt->visible();
        $columnCount = count($prompt->headers) ?: (count($visible) > 0 ? count($this->normalizeRow($visible[0], null)) : 0);

        if ($columnCount === 0) {
            return [];
        }

        // Start with cached max widths or zeros
        $widths = $prompt->maxColumnWidths ?: array_fill(0, $columnCount, 0);

        // Ensure we have enough columns
        while (count($widths) < $columnCount) {
            $widths[] = 0;
        }

        // Check headers
        foreach ($prompt->headers as $index => $header) {
            $widths[$index] = max($widths[$index], mb_strwidth((string) $header));
        }

        // Check visible rows and update max widths
        foreach ($visible as $row) {
            $rowData = $this->normalizeRow($row, $columnCount);
            foreach ($rowData as $index => $cell) {
                if (isset($widths[$index])) {
                    $widths[$index] = max($widths[$index], mb_strwidth((string) $cell));
                }
            }
        }

        // Store the updated max widths back to the prompt
        $prompt->maxColumnWidths = $widths;

        // Calculate total width needed (columns + separators + row indicator)
        $separatorWidth = (count($widths) - 1) * 3; // " │ " between columns
        $rowIndicatorWidth = 2; // "› " or "  " prefix
        $totalContentWidth = array_sum($widths) + $separatorWidth + $rowIndicatorWidth;

        // If content fits and there's extra space, distribute it proportionally
        $availableWidth = $maxWidth - $separatorWidth - $rowIndicatorWidth;

        if ($totalContentWidth < $maxWidth && $availableWidth > 0) {
            $extraSpace = $availableWidth - array_sum($widths);
            if ($extraSpace > 0) {
                // Distribute extra space proportionally to each column
                $totalCurrentWidth = array_sum($widths);
                foreach ($widths as $index => $width) {
                    $proportion = $totalCurrentWidth > 0 ? $width / $totalCurrentWidth : 1 / $columnCount;
                    $widths[$index] = $width + (int) floor($extraSpace * $proportion);
                }
            }
        } elseif ($totalContentWidth > $maxWidth) {
            // Shrink columns proportionally to fit
            $ratio = $availableWidth / array_sum($widths);
            $widths = array_map(fn ($w) => max(5, (int) floor($w * $ratio)), $widths);
        }

        return $widths;
    }

    /**
     * Normalize a row to an array of strings.
     *
     * @return array<int, string>
     */
    protected function normalizeRow(mixed $row, ?int $columnCount): array
    {
        if (is_array($row)) {
            return array_map(fn ($v) => (string) $v, array_values($row));
        }

        if (is_object($row)) {
            // Try to convert object to array (works for models with toArray)
            if (method_exists($row, 'toArray')) {
                $arr = $row->toArray();
                return $columnCount !== null
                    ? array_map(fn ($v) => (string) $v, array_slice(array_values($arr), 0, $columnCount))
                    : array_map(fn ($v) => (string) $v, array_values($arr));
            }

            return [(string) $row];
        }

        return [(string) $row];
    }

    /**
     * Get the page info string.
     */
    protected function getPageInfo(BrowsePrompt $prompt): string
    {
        $totalPages = $prompt->totalPages();

        if ($totalPages === null) {
            return $this->dim("page {$prompt->page}");
        }

        if ($totalPages <= 1) {
            return '';
        }

        return $this->dim("{$prompt->page}/{$totalPages}");
    }

    /**
     * The number of lines to reserve outside of the scrollable area.
     */
    public function reservedLines(): int
    {
        return 7;
    }
}

