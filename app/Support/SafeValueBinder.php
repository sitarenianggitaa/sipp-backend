<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

/**
 * ValueBinder yang menetralkan potensi formula injection pada export Excel.
 *
 * Nilai string yang diawali karakter berbahaya (`=`, `+`, `-`, `@`, tab,
 * carriage return, atau pipe) akan dipaksa disimpan sebagai tipe string
 * eksplisit, sehingga tidak dieksekusi sebagai formula oleh spreadsheet.
 * Signature method mengikuti DefaultValueBinder (PhpSpreadsheet 2.x/3.x):
 * `bindValue(Cell $cell, mixed $value): bool`.
 */

class SafeValueBinder extends DefaultValueBinder
{
    /**
     * Menyimpan nilai ke cell; string yang berpotensi menjadi formula
     * dipaksa sebagai TYPE_STRING, selain itu didelegasikan ke parent.
     *
     * @param  Cell  $cell
     * @param  mixed $value
     * @return bool
     */
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (
            is_string($value)
            && $value !== ''
            && preg_match('/^[=+\-@\t\r|]/', $value)
        ) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);
            return true;
        }

        return parent::bindValue($cell, $value);
    }
}