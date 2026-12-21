<?php

/*
 * The CDP follows the Genie design system, which is the Dashboard app's tokens (hifi-ui-plan.md). The CDP's hifi.css
 * holds a copy of the Dashboard's token block between two markers; a token changed in one file and not the other
 * fails here.
 */
test("the CDP's design tokens are the Dashboard's", function () {
    $dashboard = base_path('../dashboard/resources/css/hifi.css');

    if (! is_file($dashboard)) {
        $this->markTestSkipped('The Dashboard is not beside the CDP (a CDP-only checkout or image).');
    }

    $ours = (string) file_get_contents(resource_path('css/hifi.css'));
    expect(preg_match('~/\* DESIGN SYSTEM: start \*/\n(.*)\n/\* DESIGN SYSTEM: end \*/~s', $ours, $copy))->toBe(1);

    // The Dashboard's block: from its first :root to the comment that starts its midfi re-points.
    $theirs = (string) file_get_contents($dashboard);
    $from = strpos($theirs, ':root {');
    $to = strpos($theirs, "/*\n * The names the shared @genie/ui");
    expect($from)->not->toBeFalse()->and($to)->not->toBeFalse();

    expect(trim($copy[1]))->toBe(trim(substr($theirs, $from, $to - $from)));
});
