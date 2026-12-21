<?php

use App\Services\AiEngine\AiEngineSseParser;

test('ai engine sse parser reads named token events from fixture', function () {
    $fixture = file_get_contents(base_path('tests/fixtures/ai-engine-stream.sse'));
    $parser = new AiEngineSseParser;

    $events = $parser->feed((string) $fixture);
    $events = array_merge($events, $parser->finish());

    expect($events)->toHaveCount(5)
        ->and($events[0])->toBe(['event' => 'message_start', 'data' => '{"conversation_id":"conv-fixture-1"}'])
        ->and($events[1])->toBe(['event' => 'token', 'data' => '{"content":"Sales are "}'])
        ->and($events[2])->toBe(['event' => 'token', 'data' => '{"content":"up 12%."}'])
        ->and($events[3])->toBe(['event' => 'message_end', 'data' => '{"conversation_id":"conv-fixture-1","status":"answer"}'])
        ->and($events[4])->toBe(['event' => 'message', 'data' => '[DONE]']);
});

test('ai engine sse parser accepts typed data lines without event names', function () {
    $parser = new AiEngineSseParser;

    $events = $parser->feed("data: {\"type\":\"token\",\"content\":\"Hi\"}\n\n");

    expect($events)->toHaveCount(1)
        ->and($events[0]['data'])->toBe('{"type":"token","content":"Hi"}');
});

test('ai engine sse parser assembles multi-line data fields', function () {
    $parser = new AiEngineSseParser;

    $events = $parser->feed("event: token\ndata: line-one\ndata: line-two\n\n");

    expect($events)->toHaveCount(1)
        ->and($events[0]['data'])->toBe("line-one\nline-two");
});
