<?php

namespace Tests\Feature;

use Coderstm\Enum\LogType;
use Coderstm\Facades\Loggable;
use Coderstm\Models\Log;
use Coderstm\Models\Tax;
use Tests\TestCase;

class LoggableTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Loggable::flush();
    }

    public function test_it_logs_nothing_by_default(): void
    {
        $tax = Tax::create(['label' => 'VAT', 'rate' => 10]);

        $tax->update(['rate' => 20]);

        $tax->delete();

        $this->assertSame(0, Log::count());
    }

    public function test_it_only_logs_registered_model_events(): void
    {
        Loggable::register(Tax::class, [
            LogType::CREATED,
            LogType::DELETED,
        ]);

        $tax = Tax::create(['label' => 'VAT', 'rate' => 10]);

        $this->assertDatabaseHas('logs', [
            'logable_type' => $tax->getMorphClass(),
            'logable_id' => $tax->id,
            'type' => LogType::CREATED->value,
        ]);

        $tax->update(['rate' => 20]);

        $this->assertDatabaseMissing('logs', [
            'logable_id' => $tax->id,
            'type' => LogType::UPDATED->value,
        ]);

        $tax->delete();

        $this->assertDatabaseHas('logs', [
            'logable_id' => $tax->id,
            'type' => LogType::DELETED->value,
        ]);
    }

    public function test_updated_logs_are_scoped_to_whitelisted_attributes(): void
    {
        Loggable::register(Tax::class, [
            [LogType::UPDATED, ['rate']],
        ]);

        $tax = Tax::create(['label' => 'VAT', 'rate' => 10]);

        $tax->update(['label' => 'GST']);

        $this->assertSame(0, $tax->logs()->count());

        $tax->update(['rate' => 25]);

        $log = $tax->logs()->where('type', LogType::UPDATED->value)->first();

        $this->assertNotNull($log);
        $this->assertArrayHasKey('rate', $log->options);
        $this->assertEquals(10, $log->options['rate']['_previous']);
        $this->assertEquals(25, $log->options['rate']['_current']);
    }

    public function test_message_is_formatted_at_read_time(): void
    {
        Loggable::register(Tax::class, [LogType::CREATED]);

        Loggable::add(LogType::CREATED->value, function (Log $log): string {
            return 'FORMATTED:'.($log->options['_label'] ?? '');
        });

        $tax = Tax::create(['label' => 'VAT', 'rate' => 10]);

        $log = $tax->logs()->first();

        $this->assertNull($log->getRawOriginal('message'));
        $this->assertSame('FORMATTED:Tax', $log->message);
        $this->assertTrue(Loggable::has(LogType::CREATED->value));
    }

    public function test_message_falls_back_to_raw_value_without_formatter(): void
    {
        $tax = Tax::create(['label' => 'VAT', 'rate' => 10]);

        $log = $tax->logs()->create([
            'type' => 'notes',
            'message' => 'Raw stored note',
        ]);

        $this->assertSame('Raw stored note', $log->message);
    }
}
