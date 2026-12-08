<?php

namespace App\Enums;

/**
 * AI providers the Agent can be powered by. Values are Laravel AI SDK driver names.
 * Only providers that need nothing beyond an API key and a model are offered.
 */
enum AiProvider: string
{
    case OPENAI = 'openai';
    case ANTHROPIC = 'anthropic';
    case GEMINI = 'gemini';
    case GROQ = 'groq';
    case XAI = 'xai';
    case DEEPSEEK = 'deepseek';
    case MISTRAL = 'mistral';
    case OPENROUTER = 'openrouter';
    case COHERE = 'cohere';
    case OLLAMA = 'ollama';

    public function label(): string
    {
        return match ($this) {
            self::OPENAI => 'OpenAI',
            self::ANTHROPIC => 'Anthropic',
            self::GEMINI => 'Gemini',
            self::GROQ => 'Groq',
            self::XAI => 'xAI',
            self::DEEPSEEK => 'DeepSeek',
            self::MISTRAL => 'Mistral',
            self::OPENROUTER => 'OpenRouter',
            self::COHERE => 'Cohere',
            self::OLLAMA => 'Ollama',
        };
    }

    public function requiresApiKey(): bool
    {
        return $this !== self::OLLAMA;
    }
}
