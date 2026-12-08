<?php

namespace App\Enums;

/**
 * AI providers the Agent can be powered by: every provider of the Laravel AI SDK
 * that generates text. Values are the SDK's driver names (its Lab enum).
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
    case OLLAMA = 'ollama';
    case AZURE = 'azure';
    case BEDROCK = 'bedrock';
    case OPENAI_COMPATIBLE = 'openai-compatible';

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
            self::OLLAMA => 'Ollama',
            self::AZURE => 'Azure OpenAI',
            self::BEDROCK => 'AWS Bedrock',
            self::OPENAI_COMPATIBLE => 'Compatível com OpenAI',
        };
    }

    public function requiresApiKey(): bool
    {
        return ! in_array($this, [self::OLLAMA, self::OPENAI_COMPATIBLE], true);
    }

    /**
     * Whether the User has to say where the provider lives.
     */
    public function requiresBaseUrl(): bool
    {
        return in_array($this, [self::AZURE, self::OPENAI_COMPATIBLE], true);
    }

    public function requiresRegion(): bool
    {
        return $this === self::BEDROCK;
    }
}
