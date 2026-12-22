<?php

namespace App\Models;

use App\Enums\TemplatePurpose;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A message Meta has approved. Outside the 24 hours after a customer writes, only these can be sent.
 *
 * @property int $id
 * @property string $name
 * @property string $language
 * @property string $status
 * @property string $body
 * @property TemplatePurpose|null $purpose
 * @property list<string>|null $variables
 */
#[Fillable(['name', 'language', 'status', 'body', 'purpose', 'variables'])]
class WhatsAppTemplate extends Model
{
    use SoftDeletes;

    protected $table = 'whatsapp_templates';

    protected function casts(): array
    {
        return [
            'purpose' => TemplatePurpose::class,
            'variables' => 'array',
        ];
    }

    /** The approved template chosen for a purpose, once every blank in it has something to fill it. */
    public static function readyFor(TemplatePurpose $purpose): ?self
    {
        return self::query()->where('purpose', $purpose)->where('status', 'APPROVED')->orderBy('id')->get()->first(fn (self $template) => $template->isReady());
    }

    /** How many {{1}}, {{2}}… the text has. */
    public function blanks(): int
    {
        return preg_match_all('/\{\{\s*(\d+)\s*\}\}/', $this->body, $found) ? max(array_map(intval(...), $found[1])) : 0;
    }

    public function isReady(): bool
    {
        return $this->status === 'APPROVED' && $this->purpose !== null && count(array_filter($this->variables ?? [])) === $this->blanks();
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->name))." ({$this->language})";
    }
}
