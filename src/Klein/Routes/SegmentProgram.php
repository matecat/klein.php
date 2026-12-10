<?php

declare(strict_types=1);

namespace Klein\Routes;

/**
 * A route path compiled for the segment tree by RouteSegmentCompiler.
 *
 * The URI is split on "/" (so "/users/42" gives "", "users", "42") and each step checks one
 * segment, from the first:
 * - [LITERAL, text]: the segment equals the text;
 * - [SEGMENT, regex]: the segment matches the anchored regex; the key "" accepts any non-empty
 *   segment (the "[:name]" param).
 *
 * A route ends at its last step, with the names of its whole-segment params by segment index.
 * A Segment regex with several params carries its own group names instead.
 *
 * A Tail is a route the tree cannot split exactly: its steps are only the whole segments before
 * its first cross-segment part, and the route's own regex then runs on the full URI. Its names
 * are empty, as that regex captures the params.
 */
final readonly class SegmentProgram
{
    public const string LITERAL = 's';
    public const string SEGMENT = 'r';

    /**
     * @param list<array{string, string}> $steps
     * @param array<int, string> $names Segment index => param name.
     */
    public function __construct(
        public array $steps,
        public array $names = [],
        public bool $isTail = false
    ) {
    }
}
