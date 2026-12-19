<?php

use App\Models\ChatBotSetting;
use App\Models\ChatMessage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

uses(RefreshDatabase::class);

it('uses a compatible request and records the model returned by the chat API', function (?string $storedModel, ?string $configuredModel, string $expectedModel) {
    config([
        'services.openai.api_key' => 'test-key-not-sent',
        'services.openai.base_url' => 'https://api.example.test/v1',
        'services.openai.model' => $configuredModel,
    ]);

    if ($storedModel !== null) {
        ChatBotSetting::query()->create([
            'name' => 'Assistente de teste',
            'model' => $storedModel,
            'temperature' => 0.4,
        ]);
    }

    Http::preventStrayRequests();
    Http::fake([
        'https://api.example.test/v1/chat/completions' => Http::response([
            'model' => $expectedModel,
            'choices' => [['message' => ['content' => 'Como posso ajudar?']]],
            'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 5, 'total_tokens' => 17],
        ]),
    ]);

    $sessionToken = $this->postJson(route('website.chat.session'), [])->assertOk()->json('session_token');

    $this->postJson(route('website.chat.message'), [
        'session_token' => $sessionToken,
        'message' => 'Podem explicar as condições de aluguer?',
    ])->assertOk()->assertJsonPath('assistant_message.role', 'assistant');

    Http::assertSentCount(1);
    Http::assertSent(function (Request $request) use ($expectedModel) {
        $body = $request->data();

        return $body['model'] === $expectedModel
            && $body['messages'][array_key_last($body['messages'])] === ['role' => 'user', 'content' => 'Podem explicar as condições de aluguer?']
            && ($expectedModel === 'gpt-6-luna'
                ? $body['reasoning_effort'] === 'none' && ! array_key_exists('temperature', $body)
                : $body['temperature'] === 0.4 && ! array_key_exists('reasoning_effort', $body));
    });

    expect(ChatMessage::query()->where('role', 'assistant')->latest('id')->firstOrFail())
        ->model->toBe($expectedModel)
        ->total_tokens->toBe(17);
})->with([
    'legacy stored setting has precedence and migrates' => ['gpt-4.1-mini', 'gpt-6.2-sol', 'gpt-6-luna'],
    'legacy snapshot is mapped' => ['gpt-4o-2024-11-20', 'gpt-6-luna', 'gpt-6-luna'],
    'existing environment default migrates when there is no row' => [null, 'gpt-4.1-mini', 'gpt-6-luna'],
    'missing configuration falls back to Luna' => [null, null, 'gpt-6-luna'],
    'supported stored selection is respected' => ['gpt-5.6-luna', 'gpt-6-luna', 'gpt-5.6-luna'],
]);
