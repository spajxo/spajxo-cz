<?php

namespace App\Hlasovani;

/**
 * One answer of the poll, written as a line "Name" or "Name = alias, alias".
 *
 * A comment votes for it when it contains the name, an alias or a keyword (a word of the name that no other
 * option's name has, so "koláč" votes for "Višňový koláč"). Czech inflects nouns
 * ("svíčková" → "svíčkovou"), so a word of four letters or more also matches with its last letter
 * changed and a short ending added. The option's number ("1", "2.") counts only when a comment
 * names no option, see Tally.
 */
class PollOption
{
    /** @var list<string> */
    private readonly array $patterns;

    /**
     * @param list<string> $aliases
     * @param list<string> $keywords
     */
    public function __construct(
        public readonly int $number,
        public readonly string $label,
        public readonly array $aliases = [],
        public readonly array $keywords = [],
    ) {
        $this->patterns = array_values(array_filter(array_map(self::pattern(...), [$label, ...$aliases, ...$keywords])));
    }

    /**
     * The same option with keywords: the words of its name long enough to inflect that no other option's name has.
     *
     * @param list<self> $options
     */
    public function withKeywordsAmong(array $options): self
    {
        $others = [];
        foreach ($options as $option) {
            if ($option->number !== $this->number) {
                array_push($others, ...array_map(self::stem(...), self::words($option->label)));
            }
        }
        $words = self::words($this->label);
        $keywords = count($words) > 1
            ? array_values(array_filter($words, static fn (string $word) => mb_strlen($word) >= 4 && !in_array(self::stem($word), $others, true)))
            : [];

        return new self($this->number, $this->label, $this->aliases, $keywords);
    }

    public static function fromLine(int $number, string $line): self
    {
        [$label, $aliases] = array_pad(explode('=', $line, 2), 2, '');

        return new self(
            $number,
            trim($label),
            array_values(array_filter(array_map(trim(...), preg_split('/[,;]/u', $aliases)), static fn (string $alias) => '' !== $alias)),
        );
    }

    public function matches(string $normalizedText): bool
    {
        foreach ($this->patterns as $pattern) {
            if (preg_match($pattern, $normalizedText)) {
                return true;
            }
        }

        return false;
    }

    public function matchesNumber(string $normalizedText): bool
    {
        return (bool) preg_match('~(?<![\p{L}\p{N}])(?:c\.\s*)?'.$this->number.'(?![\p{N}]|\p{L})~u', $normalizedText);
    }

    /**
     * Lowercase without diacritics, so "Svíčková" and "svickova" are the same vote.
     */
    public static function normalize(string $text): string
    {
        $text = \Normalizer::normalize(mb_strtolower($text), \Normalizer::FORM_D);

        return preg_replace('/\p{Mn}+/u', '', $text);
    }

    /**
     * @return list<string>
     */
    private static function words(string $phrase): array
    {
        return preg_split('/[^\p{L}\p{N}]+/u', self::normalize($phrase), -1, \PREG_SPLIT_NO_EMPTY);
    }

    private static function stem(string $word): string
    {
        return mb_strlen($word) >= 4 ? mb_substr($word, 0, -1) : $word;
    }

    private static function pattern(string $phrase): ?string
    {
        // Punctuation in a name ("Koláč!") is not required in the comment; a phrase without letters (emoji) is matched as written.
        $words = preg_match('/[\p{L}\p{N}]/u', $phrase)
            ? self::words($phrase)
            : preg_split('/\s+/u', self::normalize($phrase), -1, \PREG_SPLIT_NO_EMPTY);
        if ([] === $words) {
            return null;
        }

        $parts = array_map(static function (string $word): string {
            // Inflection only for plain words long enough to have an ending; emoji and short words match as written.
            if (mb_strlen($word) >= 4 && preg_match('/^\p{L}+$/u', $word)) {
                return preg_quote(mb_substr($word, 0, -1), '~').'\p{L}{0,3}';
            }

            return preg_quote($word, '~');
        }, $words);

        // Word boundaries only next to letters and digits, so an emoji alias matches anywhere.
        $start = preg_match('/^[\p{L}\p{N}]/u', $words[0]) ? '(?<![\p{L}\p{N}])' : '';
        $end = preg_match('/[\p{L}\p{N}]$/u', end($words)) ? '(?![\p{L}\p{N}])' : '';

        return '~'.$start.implode('\s+', $parts).$end.'~u';
    }
}
