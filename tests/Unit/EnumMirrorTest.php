<?php

use App\Enums\CadenceStatus;
use App\Enums\CampaignRecipientStatus;
use App\Enums\CampaignStatus;
use App\Enums\LeadStatus;
use App\Enums\LostReason;
use App\Enums\MessageAuthor;
use App\Enums\MessageDirection;
use App\Enums\MessageStatus;
use App\Enums\MessageType;
use App\Enums\PulseWppErrorCode;
use App\Enums\ResponseMode;
use App\Enums\RunningSend;
use App\Enums\WhatsAppConnectionStatus;

/**
 * The frontend declares these PHP Enums again by hand. Only full mirrors are
 * paired here: narrower types derived from them, such as filter values or sort
 * columns, are meant to differ. A mirror lists every value as a literal: a
 * widened or aliased union would hide drift, so it fails too.
 */
test('every TypeScript mirror of a PHP Enum holds the same values', function () {
    /** Each pattern captures the union, in resources/js/types/models.ts. */
    $union = fn (string $type): string => "/^export type {$type} =([^;{]+);/m";

    $mirrors = [
        LeadStatus::class => $union('LeadStatus'),
        LostReason::class => $union('LostReason'),
        CampaignStatus::class => $union('CampaignStatus'),
        CampaignRecipientStatus::class => $union('CampaignRecipientStatus'),
        PulseWppErrorCode::class => $union('PulseWppErrorCode'),
        WhatsAppConnectionStatus::class => $union('WhatsAppConnectionStatus'),
        CadenceStatus::class => $union('CadenceStatus'),
        ResponseMode::class => $union('ResponseMode'),
        MessageDirection::class => $union('MessageDirection'),
        MessageType::class => $union('MessageType'),
        MessageAuthor::class => $union('MessageAuthor'),
        MessageStatus::class => $union('MessageStatus'),
        /** Declared inline, as the `type` of a running send. */
        RunningSend::class => '/^export type RunningSend = \{[^}]*?^\s*type:([^;]+);/m',
    ];

    $models = file_get_contents(dirname(__DIR__, 2).'/resources/js/types/models.ts');
    /** Comments may hold quotes or semicolons, which would confuse the patterns. */
    $models = preg_replace('#/\*.*?\*/|//[^\n]*#s', '', $models);

    $drift = [];

    foreach ($mirrors as $enum => $pattern) {
        $name = class_basename($enum);

        if (! preg_match($pattern, $models, $declaration)) {
            $drift[$name] = 'TypeScript type not found in resources/js/types/models.ts';

            continue;
        }

        $members = array_values(array_filter(array_map(trim(...), explode('|', $declaration[1])), fn (string $member): bool => $member !== ''));
        $notLiterals = preg_grep("/^'[^']*'$/", $members, PREG_GREP_INVERT);

        if ($notLiterals !== []) {
            $drift[$name] = 'not a string literal, so it cannot be compared: '.implode(', ', $notLiterals);

            continue;
        }

        $literals = array_map(fn (string $member): string => trim($member, "'"), $members);

        $cases = array_column($enum::cases(), 'value');
        $missing = array_diff($cases, $literals);
        $extra = array_diff($literals, $cases);

        if ($missing !== [] || $extra !== []) {
            $drift[$name] = sprintf(
                'missing in TypeScript: [%s], not in the PHP Enum: [%s]',
                implode(', ', $missing),
                implode(', ', $extra),
            );
        }
    }

    expect($drift)->toBe([]);
});
