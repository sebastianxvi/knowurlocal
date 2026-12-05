<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Translation-specific guardrails around the shared Groq API transport.
 *
 * The chatbot and translator share Groq credentials and endpoint, but this
 * adapter always selects the separately configured translation model.
 */
class GroqTranslationService
{
    public function __construct(private GroqService $groq)
    {
    }

    public function chat(
        array $messages,
        float $temperature = 0.0,
        ?array $responseFormat = null,
        ?int $timeout = null,
        ?int $connectTimeout = null,
        ?int $maxAttempts = null,
        ?callable $responseValidator = null,
        ?array $candidateModels = null,
        ?array $requestOptions = null
    ): array {
        $apiKey = trim((string) config('services.groq.api_key'));
        $model = trim((string) config('services.groq_translation.model', 'openai/gpt-oss-120b'));
        if ($apiKey === '' || $model === '') {
            throw new RuntimeException('Groq FAQ translation configuration is incomplete.');
        }

        if ($this->isConfiguredChatbotModel($model)) {
            throw new RuntimeException('The FAQ translation model must differ from the chatbot model.');
        }

        $inputCharacters = 0;
        foreach ($messages as $message) {
            $inputCharacters += mb_strlen((string) ($message['content'] ?? ''), 'UTF-8');
        }

        $maxInputCharacters = max(
            1000,
            (int) config('services.groq_translation.max_input_characters', 12000)
        );
        if ($inputCharacters > $maxInputCharacters) {
            throw new RuntimeException('FAQ translation input exceeds the configured character limit.');
        }

        if (Cache::has('groq-translation:provider-cooldown')) {
            throw new RuntimeException('Groq FAQ translation is temporarily paused after a provider rate limit.');
        }

        $perMinuteLimit = max(1, (int) config('services.groq_translation.requests_per_minute', 8));
        $perDayLimit = max(1, (int) config('services.groq_translation.requests_per_day', 50));
        $minuteKey = 'groq-translation:requests:minute';
        $dayKey = 'groq-translation:requests:day:' . now()->toDateString();

        if (RateLimiter::tooManyAttempts($minuteKey, $perMinuteLimit)) {
            throw new RuntimeException('Groq FAQ translation rate limit reached. Please wait a minute and try again.');
        }
        if (RateLimiter::tooManyAttempts($dayKey, $perDayLimit)) {
            throw new RuntimeException('The daily Groq FAQ translation budget has been reached. Please try again tomorrow.');
        }

        // Count before dispatch so concurrent requests cannot all pass together.
        RateLimiter::hit($minuteKey, 60);
        RateLimiter::hit($dayKey, 86400);

        $maxOutputTokens = max(128, (int) config('services.groq_translation.max_output_tokens', 4096));
        $requestedOutputTokens = max(
            128,
            (int) data_get($requestOptions, 'max_completion_tokens', $maxOutputTokens)
        );
        $requestOptions = array_replace($requestOptions ?? [], [
            'max_completion_tokens' => min($maxOutputTokens, $requestedOutputTokens),
        ]);

        try {
            return $this->groq->chat(
                $messages,
                $temperature,
                $responseFormat,
                $timeout,
                $connectTimeout,
                $maxAttempts,
                $responseValidator,
                $candidateModels,
                $requestOptions,
                $model
            );
        } catch (\Throwable $exception) {
            if ((int) $exception->getCode() === 429) {
                Cache::put('groq-translation:provider-cooldown', true, now()->addMinutes(15));
            }

            throw $exception;
        }
    }

    private function isConfiguredChatbotModel(string $translationModel): bool
    {
        $provider = strtolower(trim((string) config('services.chatbot_ai.provider', 'groq')));
        if ($provider === 'openrouter') {
            $chatbotModels = [
                config('services.openrouter.model'),
                ...((array) config('services.openrouter.retrieval_models', [])),
            ];

            $fallbackModels = config('services.openrouter.fallback_models', []);
            if (is_string($fallbackModels)) {
                $fallbackModels = explode(',', $fallbackModels);
            }
            if (is_array($fallbackModels)) {
                $chatbotModels = [...$chatbotModels, ...$fallbackModels];
            }
        } else {
            $chatbotModels = [config('services.groq.model', 'openai/gpt-oss-20b')];
        }

        $chatbotModels = array_values(array_filter(array_map(
            static fn ($candidate): string => strtolower(trim((string) $candidate)),
            $chatbotModels
        )));

        return in_array(strtolower(trim($translationModel)), $chatbotModels, true);
    }
}
