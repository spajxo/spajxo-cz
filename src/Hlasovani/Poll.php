<?php

namespace App\Hlasovani;

use Symfony\Component\HttpFoundation\Request;

/**
 * The question, its options and the rules for counting comment votes.
 */
class Poll
{
    public const int MAX_OPTIONS = 10;

    /**
     * @param list<PollOption> $options
     * @param list<string>     $excluded lowercased usernames without @
     */
    public function __construct(
        public readonly string $question,
        public readonly array $options,
        public readonly bool $onePerUser = true,
        public readonly bool $includeReplies = false,
        public readonly array $excluded = [],
    ) {
    }

    public static function fromRequest(Request $request): self
    {
        $lines = preg_split('/\R/u', $request->request->getString('options'));
        $lines = array_values(array_filter(array_map(trim(...), $lines), static fn (string $line) => '' !== $line && !str_starts_with($line, '=')));
        if (count($lines) < 2) {
            throw new \InvalidArgumentException('Zadej aspoň dvě možnosti, každou na samostatný řádek.');
        }
        if (count($lines) > self::MAX_OPTIONS) {
            throw new \InvalidArgumentException(sprintf('Možností může být nejvýš %d.', self::MAX_OPTIONS));
        }

        $options = array_map(static fn (string $line, int $index) => PollOption::fromLine($index + 1, $line), $lines, array_keys($lines));
        $options = array_map(static fn (PollOption $option) => $option->withKeywordsAmong($options), $options);

        $excluded = preg_split('/[\s,;]+/', strtolower($request->request->getString('excluded')), -1, \PREG_SPLIT_NO_EMPTY);

        return new self(
            question: trim($request->request->getString('question')),
            options: $options,
            onePerUser: $request->request->getBoolean('one_per_user'),
            includeReplies: $request->request->getBoolean('include_replies'),
            excluded: array_values(array_map(static fn (string $name) => ltrim($name, '@'), $excluded)),
        );
    }
}
