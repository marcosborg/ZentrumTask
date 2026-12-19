<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ChatBotSetting extends Model
{
    public const DEFAULT_MODEL = 'gpt-6-luna';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'is_enabled',
        'welcome_message',
        'system_instructions',
        'model',
        'temperature',
        'max_history_messages',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'temperature' => 'decimal:2',
            'max_history_messages' => 'integer',
        ];
    }

    public static function current(): self
    {
        return static::query()->orderByDesc('id')->first() ?? new self([
            'name' => 'Zentrum Assistant',
            'is_enabled' => true,
            'welcome_message' => 'Ola! Como posso ajudar com TVDE hoje?',
            'system_instructions' => null,
            'model' => config('services.openai.model', self::DEFAULT_MODEL),
            'temperature' => 0.3,
            'max_history_messages' => 20,
        ]);
    }
}
