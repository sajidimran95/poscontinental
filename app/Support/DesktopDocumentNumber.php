<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Desktop sync stores prefixed document numbers (PC10-100088) for uniqueness.
 * Printed invoice PDF uses the public number without PC#; desk lists keep the full prefix.
 * Search still matches either form (100088 finds PC10-100088).
 */
class DesktopDocumentNumber
{
    /** PC10-100088 → 100088; plain numbers unchanged. */
    public static function display(?string $number): string
    {
        $number = trim((string) $number);
        if ($number === '') {
            return '';
        }

        if (preg_match('/^PC\d+-(.+)$/i', $number, $m)) {
            return (string) $m[1];
        }

        return $number;
    }

    /**
     * Match a typed search against stored numbers with or without PC# prefix.
     * Searching "100088" finds "PC10-100088" and "100088".
     *
     * @param  Builder|QueryBuilder  $query
     */
    public static function constrainSearch($query, string $column, string $raw): void
    {
        $raw = trim($raw);
        if ($raw === '') {
            return;
        }

        $query->where(function ($q) use ($column, $raw) {
            $q->where($column, $raw)
                ->orWhere($column, 'like', $raw.'%')
                ->orWhere($column, 'like', '%'.$raw.'%');

            if (preg_match('/^[0-9]+$/', $raw)) {
                $q->orWhere($column, 'like', '%-'.$raw);
            }

            $display = self::display($raw);
            if ($display !== '' && strcasecmp($display, $raw) !== 0) {
                $q->orWhere($column, $display)
                    ->orWhere($column, 'like', $display.'%')
                    ->orWhere($column, 'like', '%-'.$display);
            }
        });
    }
}
