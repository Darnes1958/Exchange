<?php

namespace App\Filament\Forms;

use Closure;
use Filament\Forms\Components\TextInput as BaseTextInput;

class TextInput extends BaseTextInput
{
    public function numeric(bool|Closure $condition = true): static
    {
        parent::numeric($condition);

        $this->stripCharacters(fn (self $component): array => $component->isNumeric() ? [','] : []);
        $this->type(fn (self $component): ?string => $component->isNumeric() ? 'text' : null);

        return $this;
    }

    public function getDefaultStateCasts(): array
    {
        if (! $this->isNumeric()) {
            return parent::getDefaultStateCasts();
        }

        $decimals = 0;

        foreach ($this->extraInputAttributes as $attributes) {
            if (is_array($attributes) && isset($attributes['data-number-decimals'])) {
                $decimals = (int) $attributes['data-number-decimals'];
            }
        }

        return [
            new FormattedNumberStateCast(
                isInteger: $this->isInteger(),
                decimals: $decimals > 0 ? $decimals : null,
            ),
        ];
    }

    public function getExtraInputAttributes(): array
    {
        $attributes = parent::getExtraInputAttributes();

        if ($this->isNumeric()) {
            $attributes['data-number-format'] = '1';
        }

        return $attributes;
    }
}
