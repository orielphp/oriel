<?php

declare(strict_types=1);

namespace Oriel\Oriel\Schema\Components\Table\Concerns;

use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;
use Oriel\Oriel\Support\Contracts\HasLabel;
use Stringable;

/**
 * v5's record title: what names a record, here the row link drawn over a blank cell (`_label`).
 * The title closure first, then the title attribute, then the model label, as v5's
 * getRecordTitle() reads them.
 */
trait HasRecords
{
    private string|Closure|null $recordTitle = null;

    private string|Closure|null $recordTitleAttribute = null;

    private string|Closure|null $modelLabel = null;

    private string|Closure|null $pluralModelLabel = null;

    public function recordTitle(string|Closure|null $title): static
    {
        $this->recordTitle = $title;

        return $this;
    }

    public function recordTitleAttribute(string|Closure|null $attribute): static
    {
        $this->recordTitleAttribute = $attribute;

        return $this;
    }

    public function modelLabel(string|Closure|null $label): static
    {
        $this->modelLabel = $label;

        return $this;
    }

    public function pluralModelLabel(string|Closure|null $label): static
    {
        $this->pluralModelLabel = $label;

        return $this;
    }

    public function getRecordTitle(Model $record): string
    {
        $title = $this->evaluate($this->recordTitle, ['record' => $record]);
        $attribute = $this->getRecordTitleAttribute();

        if ($attribute !== null && $attribute !== '') {
            $title ??= $record->getAttributeValue($attribute);
        }

        $title ??= $this->modelLabelFor($record);

        return match (true) {
            $title instanceof HasLabel => (string) $title->getLabel(),
            $title instanceof BackedEnum => (string) $title->value,
            default => is_scalar($title) || $title instanceof Stringable ? (string) $title : $this->modelLabelFor($record),
        };
    }

    public function hasCustomRecordTitle(): bool
    {
        return $this->recordTitle !== null;
    }

    public function getRecordTitleAttribute(): ?string
    {
        $attribute = $this->evaluate($this->recordTitleAttribute);

        return is_string($attribute) ? $attribute : null;
    }

    /** v5's `getModelLabel()`: set, else the query's model as words, else "record" for a table with none. */
    private function tableModelLabel(): string
    {
        $label = $this->evaluate($this->modelLabel);

        return match (true) {
            is_string($label) && $label !== '' => $label,
            $this->query !== null => Str::of(class_basename($this->query->getModel()))->headline()->lower()->toString(),
            default => Str::lower($this->chrome('resources.record')),
        };
    }

    /** v5's `getPluralModelLabel()`: set, else the model label made plural. */
    private function tablePluralModelLabel(): string
    {
        $label = $this->evaluate($this->pluralModelLabel);

        return is_string($label) && $label !== '' ? $label : Str::plural($this->tableModelLabel());
    }

    /** Set, else the record's class as words, as v5's get_model_label() derives it. */
    private function modelLabelFor(Model $record): string
    {
        $label = $this->evaluate($this->modelLabel);

        return is_string($label) && $label !== '' ? $label : Str::of(class_basename($record))->headline()->lower()->toString();
    }
}
