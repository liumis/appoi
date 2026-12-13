<?php

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Model;

trait HasSingleDefault
{
    public static function bootHasSingleDefault(): void
    {
        static::saving(function (Model $template): void {
            if (! $template->getAttribute('is_default')) {
                return;
            }

            $template->newQuery()
                ->where('is_default', true)
                ->when($template->exists, fn ($query) => $query->whereKeyNot($template->getKey()))
                ->update(['is_default' => false]);
        });
    }
}
