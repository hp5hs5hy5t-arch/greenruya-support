<?php
declare(strict_types=1);

/** Static ring markup for server-rendered pages (login, splash). Same geometry as greenruya.com. */
function ring_svg(string $cls = ''): string
{
    $outer = 'M0 260a260 260 0 1 0 520 0a260 260 0 1 0 -520 0ZM118.5 260a141.5 141.5 0 1 0 283.0 0a141.5 141.5 0 1 0 -283.0 0Z';
    $top = 'M118.5 260A141.5 141.5 0 0 1 401.5 260H329A69 69 0 0 0 191 260Z';
    $bot = 'M118.5 260A141.5 141.5 0 0 0 401.5 260H329A69 69 0 0 1 191 260Z';
    return '<svg class="ring-loader ' . htmlspecialchars($cls, ENT_QUOTES) . '" viewBox="0 0 520 520" aria-hidden="true" focusable="false">'
        . '<path class="rl-o" fill-rule="evenodd" d="' . $outer . '"/>'
        . '<g class="rl-in"><path class="rl-t" d="' . $top . '"/><path class="rl-b" d="' . $bot . '"/></g></svg>';
}
