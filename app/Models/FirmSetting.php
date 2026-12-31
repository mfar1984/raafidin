<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * One setting shared by the whole firm, kept as JSON.
 */
#[Fillable(['key', 'value'])]
class FirmSetting extends Model
{
    /** The settings the screen may save. */
    public const KEYS = ['templates', 'workdays'];

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['value' => 'array'];
    }

    /**
     * Every saved setting by its key. A setting that was never saved is left out.
     *
     * @return array<string, mixed>
     */
    public static function everything(): array
    {
        return static::whereIn('key', self::KEYS)->get()->mapWithKeys(fn (self $s) => [$s->key => $s->value])->all();
    }
}
