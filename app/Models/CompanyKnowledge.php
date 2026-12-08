<?php

namespace App\Models;

use App\Models\Scopes\CompanyKnowledgeOwnerScope;
use Database\Factories\CompanyKnowledgeFactory;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * One piece of a User's Company knowledge, as plain text: either the text they
 * wrote (no file name, at most one per User) or the text of a PDF they sent.
 * The whole of it is read through LoadCompanyKnowledgeAction.
 *
 * @property int $id
 * @property int $user_id
 * @property string|null $file_name
 * @property string $content
 */
#[ScopedBy([CompanyKnowledgeOwnerScope::class])]
class CompanyKnowledge extends Model
{
    /** @use HasFactory<CompanyKnowledgeFactory> */
    use HasFactory;

    /** Ceiling for everything together, since it all goes into the prompt (ADR 0007). */
    public const int MAX_CHARACTERS = 50_000;

    /** Matches PHP's default upload_max_filesize. */
    public const int MAX_PDF_KILOBYTES = 2048;

    protected $fillable = [
        'file_name',
        'content',
    ];

    /**
     * The "booted" method of the model.
     */
    protected static function booted(): void
    {
        static::creating(function (CompanyKnowledge $knowledge): void {
            $knowledge->user_id ??= (int) Auth::id();
        });
    }
}
