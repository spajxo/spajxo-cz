<?php

namespace App\Hlasovani;

use App\Losovani\Comment;
use App\Losovani\Post;

/**
 * Counts the comments as votes: each comment votes for the one option it names.
 */
class Tally
{
    /**
     * @return array{
     *     entries: list<array{comment: Comment, option: ?PollOption, reason: ?string}>,
     *     results: list<array{option: PollOption, votes: int, percent: int, leading: bool}>,
     *     votes: int,
     *     voters: int,
     *     countedAt: \DateTimeImmutable,
     * }
     */
    public function run(Post $post, Poll $poll): array
    {
        $entries = [];
        $votes = array_fill(0, count($poll->options), 0);
        $voted = [];

        // Comments keep the pasted order, so with one vote per account the first vote counts.
        foreach ($post->comments as $comment) {
            $username = strtolower($comment->username);
            $chosen = in_array($username, $poll->excluded, true) || ($comment->isReply && !$poll->includeReplies)
                ? []
                : $this->chosen($comment, $poll);

            $reason = match (true) {
                in_array($username, $poll->excluded, true) => 'vyřazený účet',
                $comment->isReply && !$poll->includeReplies => 'odpověď na komentář',
                [] === $chosen => 'nehlasuje pro žádnou možnost',
                count($chosen) > 1 => 'víc možností: '.implode(', ', array_map(static fn (PollOption $option) => $option->label, $chosen)),
                $poll->onePerUser && isset($voted[$username]) => 'účet už hlasoval',
                default => null,
            };

            $option = 1 === count($chosen) ? $chosen[0] : null;
            if (null === $reason) {
                $voted[$username] = true;
                ++$votes[$option->number - 1];
            }
            $entries[] = ['comment' => $comment, 'option' => null === $reason ? $option : null, 'reason' => $reason];
        }

        $total = array_sum($votes);
        $percents = self::percents($votes);
        $max = max($votes);
        $results = [];
        foreach ($poll->options as $index => $option) {
            $results[] = [
                'option' => $option,
                'votes' => $votes[$index],
                'percent' => $percents[$index],
                'leading' => $max > 0 && $votes[$index] === $max,
            ];
        }

        return [
            'entries' => $entries,
            'results' => $results,
            'votes' => $total,
            'voters' => count($voted),
            'countedAt' => new \DateTimeImmutable('now', new \DateTimeZone('Europe/Prague')),
        ];
    }

    /**
     * Options the comment names; its option numbers count only when it names none, so "svíčková, 2× týdně" stays one vote.
     *
     * @return list<PollOption>
     */
    private function chosen(Comment $comment, Poll $poll): array
    {
        // Tagged accounts are not votes, even when a username contains an option's name.
        $text = PollOption::normalize(preg_replace('/@[A-Za-z0-9._]{1,30}/', ' ', $comment->text));

        $named = array_values(array_filter($poll->options, static fn (PollOption $option) => $option->matches($text)));
        if ([] !== $named) {
            return $named;
        }

        return array_values(array_filter($poll->options, static fn (PollOption $option) => $option->matchesNumber($text)));
    }

    /**
     * Whole percentages, rounded each on its own as Instagram does, so equal votes show the same number
     * even when the sum ends up at 99 or 101.
     *
     * @param list<int> $votes
     *
     * @return list<int>
     */
    private static function percents(array $votes): array
    {
        $total = array_sum($votes);

        return array_map(static fn (int $count) => 0 === $total ? 0 : (int) round($count * 100 / $total), $votes);
    }
}
