<?php

namespace Coderstm\Models;

use Coderstm\Database\Factories\NotificationFactory;
use Coderstm\Services\NotificationTemplateRenderer;
use Coderstm\Traits\Core;
use Illuminate\Database\Eloquent\Model;

class Notification extends Model
{
    use Core;

    // Use a distinct table name to avoid clashing with Laravel's database notifications table
    protected $table = 'notification_templates';

    protected $fillable = [
        'label',
        'subject',
        'type',
        'content',
        'text',
        'is_active',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    /**
     * Create a new factory instance for the model.
     */
    protected static function newFactory()
    {
        return NotificationFactory::new();
    }

    public static function default($type = null): ?static
    {
        return static::where('type', $type)->first();
    }

    public function isActive(): bool
    {
        return (bool) $this->is_active;
    }

    /**
     * Render template with data
     */
    public function render(array $data = []): array
    {
        $renderer = app(NotificationTemplateRenderer::class);

        $content = $renderer->render($this->content, $data);

        return [
            'subject' => $renderer->render($this->subject, $data),
            'content' => $content,
            'text' => $this->text
                ? $renderer->render($this->text, $data)
                : html_text($content),
        ];
    }

    /**
     * Validate template syntax
     */
    public function validate(): array
    {
        $renderer = app(NotificationTemplateRenderer::class);

        return [
            'subject' => $renderer->validate($this->subject),
            'content' => $renderer->validate($this->content),
        ];
    }
}
