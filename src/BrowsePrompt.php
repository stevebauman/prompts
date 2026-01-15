<?php

namespace Laravel\Prompts;

use Closure;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Support\Collection;

class BrowsePrompt extends Prompt
{
    use Concerns\Scrolling;

    /**
     * The table headers.
     *
     * @var array<int, string>
     */
    public array $headers;

    /**
     * The current page (1-indexed to match Laravel's paginator).
     */
    public int $page = 1;

    /**
     * The total number of pages (null if unknown).
     */
    public ?int $total = null;

    /**
     * The cached rows for the current page.
     *
     * @var array<int, mixed>|null
     */
    protected ?array $cachedRows = null;

    /**
     * The maximum column widths seen across all pages.
     *
     * @var array<int, int>
     */
    public array $maxColumnWidths = [];

    /**
     * The closure to fetch rows.
     *
     * @var Closure(int $page, int $perPage): (Paginator|array<int, mixed>|Collection<int, mixed>)
     */
    public Closure $rows;

    /**
     * Create a new BrowsePrompt instance.
     *
     * @param  array<int, string>|Collection<int, string>  $headers
     * @param  Closure(int $page, int $perPage): (Paginator|array<int, mixed>|Collection<int, mixed>)  $rows
     */
    public function __construct(
        public string $label,
        array|Collection $headers,
        Closure $rows,
        public int $perPage = 5,
        public mixed $default = null,
        public string $hint = '',
        public bool|string $required = true,
        public mixed $validate = null,
        public ?Closure $transform = null,
    ) {
        $this->headers = $headers instanceof Collection ? $headers->all() : $headers;
        $this->rows = $rows;
        $this->scroll = $perPage;

        $this->initializeScrolling(0);

        $this->on('key', fn ($key) => match ($key) {
            Key::UP, Key::UP_ARROW, Key::CTRL_P, 'k' => $this->highlightPrevious($this->countVisibleRows()),
            Key::DOWN, Key::DOWN_ARROW, Key::CTRL_N, 'j' => $this->highlightNext($this->countVisibleRows()),
            Key::LEFT, Key::LEFT_ARROW, Key::CTRL_B, 'h' => $this->previousPage(),
            Key::RIGHT, Key::RIGHT_ARROW, Key::CTRL_F, 'l' => $this->nextPage(),
            Key::oneOf([Key::HOME, Key::CTRL_A], $key) => $this->highlight(0),
            Key::oneOf([Key::END, Key::CTRL_E], $key) => $this->highlight($this->countVisibleRows() - 1),
            Key::ENTER => $this->submit(),
            default => null,
        });
    }

    /**
     * Fetch the rows for the current page.
     *
     * @return array<int, mixed>
     */
    protected function fetchRows(): array
    {
        if ($this->cachedRows !== null) {
            return $this->cachedRows;
        }

        $result = ($this->rows)($this->page, $this->perPage);

        if ($result instanceof Paginator) {
            $this->total = $result->lastPage();
            $this->cachedRows = array_values($result->items());
        } elseif ($result instanceof Collection) {
            $this->cachedRows = array_values($result->all());
        } else {
            $this->cachedRows = array_values($result);
        }

        return $this->cachedRows;
    }

    /**
     * Get the selected row.
     */
    public function value(): mixed
    {
        if (static::$interactive === false) {
            return $this->default;
        }

        $rows = $this->fetchRows();

        return $rows[$this->highlighted] ?? null;
    }

    /**
     * Get the visible rows for the current page.
     *
     * @return array<int, mixed>
     */
    public function visible(): array
    {
        return $this->fetchRows();
    }

    /**
     * Count the visible rows on the current page.
     */
    protected function countVisibleRows(): int
    {
        return count($this->visible());
    }

    /**
     * Get the total number of pages.
     */
    public function totalPages(): ?int
    {
        return $this->total;
    }

    /**
     * Go to the previous page.
     */
    protected function previousPage(): void
    {
        if ($this->page > 1) {
            $this->page--;
            $this->cachedRows = null;
            $this->highlighted = 0;
            $this->firstVisible = 0;
        }
    }

    /**
     * Go to the next page.
     */
    protected function nextPage(): void
    {
        if ($this->total !== null && $this->page >= $this->total) {
            return;
        }

        // Speculatively fetch the next page to see if it has data.
        $nextPage = $this->page + 1;

        $result = ($this->rows)($nextPage, $this->perPage);

        $items = match (true) {
            $result instanceof Paginator => array_values($result->items()),
            $result instanceof Collection => array_values($result->all()),
            default => array_values($result),
        };

        if (empty($items)) {
            return;
        }

        $this->page = $nextPage;
        $this->cachedRows = $items;

        if ($result instanceof Paginator) {
            $this->total = $result->lastPage();
        }

        $this->highlighted = 0;
        $this->firstVisible = 0;
    }

    /**
     * Get the label for the selected row.
     */
    public function label(): string
    {
        $row = $this->value();

        if (is_array($row)) {
            return implode(', ', array_map(fn ($v) => (string) $v, $row));
        }

        if (is_object($row) && method_exists($row, '__toString')) {
            return (string) $row;
        }

        return '';
    }
}

