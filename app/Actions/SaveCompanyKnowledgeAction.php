<?php

namespace App\Actions;

use App\Models\CompanyKnowledge;
use App\Models\User;
use Illuminate\Validation\ValidationException;

final class SaveCompanyKnowledgeAction
{
    /**
     * Save one piece of Company knowledge, unless the whole would pass the
     * ceiling.
     *
     * @param  string  $errorField  The form field that is told about the ceiling.
     *
     * @throws ValidationException
     */
    public function execute(User $user, CompanyKnowledge $knowledge, string $content, string $errorField): void
    {
        $others = $user->companyKnowledge()
            ->when($knowledge->exists, fn ($query) => $query->whereKeyNot($knowledge->getKey()))
            ->get()
            ->sum(fn (CompanyKnowledge $other): int => mb_strlen($other->content));

        $total = $others + mb_strlen($content);

        if ($total > CompanyKnowledge::MAX_CHARACTERS) {
            throw ValidationException::withMessages([
                $errorField => sprintf(
                    'O conhecimento da empresa passaria do limite de %s caracteres (%s no total). Reduza o texto ou remova um PDF.',
                    number_format(CompanyKnowledge::MAX_CHARACTERS, thousands_separator: '.'),
                    number_format($total, thousands_separator: '.'),
                ),
            ]);
        }

        $knowledge->content = $content;

        $user->companyKnowledge()->save($knowledge);
    }
}
