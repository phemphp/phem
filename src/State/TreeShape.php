<?php

/*
 * This file is part of the Phem package.
 *
 * (c) Yonel Ceruto <open@yceruto.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

declare(strict_types=1);

namespace Phem\State;

use Phem\Rendering\Fiber;
use Phem\Rendering\Tree;

/**
 * The shape of the last render of a page: for each fiber, the id of its parent, the hash of its
 * own HTML (see Fiber::$ownHtml), and whether it read a context (a consumer). The browser keeps
 * it in the signed state.
 */
final class TreeShape
{
    private const FIBER_PREFIX = 'phem';

    private const CONSUMER = 'c';

    /**
     * An entry of the string of the shape: 8 characters of id, 8 characters of hash or none, the
     * depth, then `c` for a consumer.
     */
    private const ENTRY = '/\G(?<id>[A-Za-z0-9_-]{8})(?<hash>[A-Za-z0-9_-]{8}(?=\d))?(?<depth>\d{1,8})(?<consumer>c)?(?:,|\z)/';

    /**
     * @var array<string, list<string>>|null parent id => child ids
     */
    private ?array $children = null;
    /**
     * @var array<string, string>|null fiber id => the id of the next child of its parent
     */
    private ?array $next = null;
    /**
     * @var array<string, true>|null the consumers and their ancestors
     */
    private ?array $toConsumers = null;

    /**
     * @param array<string, array{0: string|null, 1: string|null, 2?: true}> $fibers  fiber id => [parent id, hash, and true for a consumer]
     * @param array<string, true>                                            $missing the ids of the missing fibers (see withMissing())
     */
    public function __construct(
        public readonly array $fibers = [],
        public readonly array $missing = [],
    ) {
    }

    /**
     * The shape of the page after the last pass of a tree.
     */
    public static function of(Tree $tree): self
    {
        return self::ofPage($tree, $tree->page());
    }

    /**
     * The shape of the page of a tree (see Tree::page()).
     *
     * @param array<string, array{0: string|null, 1: Fiber|null}> $page
     */
    public static function ofPage(Tree $tree, array $page): self
    {
        $fibers = [];
        foreach ($page as $id => [$parent, $fiber]) {
            $fibers[$id] = null !== $fiber
                ? [$parent, $fiber->holdsRoot ? null : self::hash($fiber->ownHtml[$fiber->pass] ?? '')]
                : [$parent, $tree->shape->hashOf($id)];
            if (null !== $fiber ? [] !== $fiber->contexts : $tree->shape->isConsumer($id)) {
                $fibers[$id][] = true;
            }
        }

        return new self($fibers);
    }

    /**
     * The shape in the string of the state (see encode()). A value with another form gives an
     * empty shape: then the event renders the full page.
     *
     * @param mixed $data the value of the `_tree` key
     */
    public static function decode(mixed $data): self
    {
        if (!\is_string($data) || '' === $data) {
            return new self();
        }

        $entries = explode(',', $data);
        if (preg_match_all(self::ENTRY, $data, $m, \PREG_PATTERN_ORDER | \PREG_UNMATCHED_AS_NULL) !== \count($entries)) {
            return new self();
        }

        // All the ids in one call: 8 characters are 6 bytes.
        $ids = str_split(bin2hex(self::fromBase64(implode('', $m['id']))), 12);

        $fibers = [];
        $ancestors = [];
        $last = -1;
        foreach ($ids as $i => $id) {
            $id = self::FIBER_PREFIX.$id;
            $depth = (int) $m['depth'][$i];
            // An entry is one level deeper than the one before it at most.
            if (isset($fibers[$id]) || $depth > $last + 1) {
                return new self();
            }

            $fibers[$id] = [$ancestors[$depth - 1] ?? null, $m['hash'][$i]];
            if (null !== $m['consumer'][$i]) {
                $fibers[$id][] = true;
            }

            $ancestors[$depth] = $id;
            $last = $depth;
        }

        return new self($fibers);
    }

    /**
     * The shape as one string, for the state: the fibers from the page down, in their order,
     * separated by a comma. Each fiber is its id, its hash, and its depth (0 for the page).
     */
    public function encode(): string
    {
        $depths = [];
        foreach ($this->fibers as $id => [$parent]) {
            if (null === $parent || !$this->has($parent)) {
                $this->addDepths($id, 0, $depths);
            }
        }

        $codes = self::codes(array_keys($depths));

        $entries = [];
        foreach ($depths as $id => $depth) {
            $entries[] = $codes[\count($entries)].$this->fibers[$id][1].$depth.($this->isConsumer($id) ? self::CONSUMER : '');
        }

        return implode(',', $entries);
    }

    /**
     * A 48-bit hash in 8 base64url characters: it only tells whether the HTML of a fiber
     * changed, and the state stays small.
     */
    public static function hash(string $html): string
    {
        return self::toBase64(substr(hash('xxh3', $html, true), 0, 6));
    }

    /**
     * The shape with the fibers that have no element in the browser: they rendered, and the page does
     * not have their HTML. A parent that only reads its slot (`{% if children is not empty %}`)
     * does this. The browser tells them, because only it knows the full page: a kept fiber has HTML
     * that the server does not render again. A missing fiber renders with its parent, and it goes to
     * the browser with its full HTML: an id too many only makes the answer longer.
     *
     * @param list<string> $ids
     */
    public function withMissing(array $ids): self
    {
        return new self($this->fibers, array_fill_keys($ids, true));
    }

    /**
     * The shape with some subtrees of another shape of the page, in the place of the ones that it
     * has (see JoinedState).
     *
     * @param list<string> $ids the fibers at the top of the subtrees
     */
    public function withSubtrees(self $other, array $ids): self
    {
        $fibers = $this->fibers;
        foreach ($ids as $id) {
            // The top fiber keeps its place in its parent.
            $fibers = array_diff_key($fibers, array_flip(\array_slice($this->subtree($id), 1)));
            foreach ($other->subtree($id) as $fiber) {
                $fibers[$fiber] = $other->fibers[$fiber];
            }
        }

        return new self($fibers, $this->missing);
    }

    /**
     * Whether the browser has no element for a fiber: it is missing, or in a missing fiber.
     */
    public function isMissing(string $id): bool
    {
        for ($current = [] !== $this->missing ? $id : null; null !== $current; $current = $this->parentOf($current)) {
            if (isset($this->missing[$current])) {
                return true;
            }
        }

        return false;
    }

    /**
     * The hash of the own HTML of a fiber in the last render, or null.
     */
    public function hashOf(string $id): ?string
    {
        return $this->fibers[$id][1] ?? null;
    }

    /**
     * Whether a fiber read a context in the last render.
     */
    public function isConsumer(string $id): bool
    {
        return $this->fibers[$id][2] ?? false;
    }

    /**
     * Whether a fiber is a consumer or has one in its subtree, in the last render.
     */
    public function leadsToConsumer(string $id): bool
    {
        if (null === $this->toConsumers) {
            $this->toConsumers = [];
            foreach (array_keys($this->fibers) as $fiber) {
                for ($current = $this->isConsumer($fiber) ? $fiber : null; null !== $current && !isset($this->toConsumers[$current]); $current = $this->parentOf($current)) {
                    $this->toConsumers[$current] = true;
                }
            }
        }

        return isset($this->toConsumers[$id]);
    }

    /**
     * The id of the parent of a fiber in the last render, or null for the page or an unknown fiber.
     */
    public function parentOf(string $id): ?string
    {
        return $this->fibers[$id][0] ?? null;
    }

    public function has(string $id): bool
    {
        return isset($this->fibers[$id]);
    }

    /**
     * The fiber with no parent: the page.
     */
    public function root(): ?string
    {
        foreach ($this->fibers as $id => [$parent]) {
            if (null === $parent) {
                return $id;
            }
        }

        return null;
    }

    /**
     * The children of a fiber, in their order.
     *
     * @return list<string>
     */
    public function childrenOf(string $id): array
    {
        $this->children ??= self::children($this->fibers);

        return $this->children[$id] ?? [];
    }

    /**
     * The ids of a fiber and of all the fibers in it, from the top down. Empty for an unknown fiber.
     *
     * @return list<string>
     */
    public function subtree(string $id): array
    {
        if (!$this->has($id)) {
            return [];
        }

        $ids = [$id];
        for ($i = 0; $i < \count($ids); ++$i) {
            array_push($ids, ...$this->childrenOf($ids[$i]));
        }

        return $ids;
    }

    /**
     * The next child of the parent of a fiber, in their order, or null.
     */
    public function nextSiblingOf(string $id): ?string
    {
        if (null === $this->next) {
            $this->next = [];
            $this->children ??= self::children($this->fibers);
            foreach ($this->children as $children) {
                for ($i = 1, $n = \count($children); $i < $n; ++$i) {
                    $this->next[$children[$i - 1]] = $children[$i];
                }
            }
        }

        return $this->next[$id] ?? null;
    }

    /**
     * The ids from the page to a fiber, the fiber last. Empty for an unknown fiber.
     *
     * @return list<string>
     */
    public function pathTo(string $id): array
    {
        $path = [];
        for ($current = $id; null !== $current && $this->has($current) && !\in_array($current, $path, true); $current = $this->parentOf($current)) {
            $path[] = $current;
        }

        return array_reverse($path);
    }

    /**
     * Adds the depth of a fiber and of the fibers in it, from the top down.
     *
     * @param array<string, int> $depths fiber id => depth
     */
    private function addDepths(string $id, int $depth, array &$depths): void
    {
        $depths[$id] = $depth;
        foreach ($this->childrenOf($id) as $child) {
            $this->addDepths($child, $depth + 1, $depths);
        }
    }

    /**
     * The ids in base64url, all in one call: 6 bytes are 8 characters.
     *
     * @param list<string> $ids
     *
     * @return list<string>
     */
    private static function codes(array $ids): array
    {
        $hex = '';
        foreach ($ids as $id) {
            if (1 !== preg_match('/\A'.self::FIBER_PREFIX.'[0-9a-f]{12}\z/', $id)) {
                throw new \LogicException(\sprintf('The fiber id "%s" is not an id of Fiber::idOf().', $id));
            }

            $hex .= substr($id, \strlen(self::FIBER_PREFIX));
        }

        return '' !== $hex ? str_split(self::toBase64((string) hex2bin($hex)), 8) : [];
    }

    private static function toBase64(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    private static function fromBase64(string $code): string
    {
        return (string) base64_decode(strtr($code, '-_', '+/'), true);
    }

    /**
     * @param array<string, array{0: string|null, 1: string|null, 2?: true}> $fibers
     *
     * @return array<string, list<string>>
     */
    private static function children(array $fibers): array
    {
        $children = [];
        foreach ($fibers as $id => [$parent]) {
            if (null !== $parent) {
                $children[$parent][] = $id;
            }
        }

        return $children;
    }
}
