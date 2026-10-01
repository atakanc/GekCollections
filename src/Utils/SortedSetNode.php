<?php /** @noinspection PhpSuspiciousNameCombinationInspection */

namespace Gek\Collections\Utils;


use Gek\Collections\Stack;

/**
 * @internal
 */
class SortedSetNode
{
    #region props

    public mixed $item = null;

    public ?self $left = null;

    public ?self $right = null;

    public NodeColor $color;

    #endregion props

    #region ctor

    /**
     * @param mixed|null $item
     * @param NodeColor $color
     */
    public function __construct(mixed $item, NodeColor $color)
    {
        $this->item = $item;
        $this->color = $color;
    }

    #endregion ctor

    #region methods

    /**
     * @return bool
     */
    public function isBlack(): bool
    {
        return $this->color == NodeColor::Black;
    }

    /**
     * @return bool
     */
    public function isRed(): bool
    {
        return $this->color == NodeColor::Red;
    }

    /**
     * @return bool
     */
    public function is2Node(): bool
    {
        return $this->isBlack() && self::isNullOrBlack($this->left) && self::isNullOrBlack($this->right);
    }

    /**
     * @return bool
     */
    public function is4Node(): bool
    {
        return self::isNonNullRed($this->left) && self::isNonNullRed($this->right);
    }

    /**
     * @return void
     */
    public function colorBlack(): void
    {
        $this->color = NodeColor::Black;
    }

    /**
     * @return void
     */
    public function colorRed(): void
    {
        $this->color = NodeColor::Red;
    }

    /**
     * @return self
     */
    public function deepClone(): self
    {
        $newRoot = $this->shallowClone();
        $pendingNodes = new Stack();
        $pendingNodes->push([$this, $newRoot]);


        while ($pendingNodes->tryPop($next)) {

            /** @var self $clonedNode */
            $clonedNode = null;

            if ($next[0]->left instanceof self) {
                $clonedNode = $next[0]->left->shallowClone();
                $next[1]->left = $clonedNode;
                $pendingNodes->push([$next[0]->left, $clonedNode]);
            }

            if ($next[0]->right instanceof self) {
                $clonedNode = $next[0]->right->shallowClone();
                $next[1]->right = $clonedNode;
                $pendingNodes->push([$next[0]->right, $clonedNode]);
            }
        }

        return $newRoot;

    }

    /**
     * @param SortedSetNode|null $current
     * @param SortedSetNode|null $sibling
     * @return TreeRotation
     */
    public function getRotation(?self $current, ?self $sibling): TreeRotation
    {
        assert(($this->isNonNullRed($sibling->left) || $this->isNonNullRed($sibling->right)) === true, 'sibling must have a red child');
        assert($this->hasChildren($current, $sibling) === true, 'node must have both children');
        $currentIsLeftChild = $this->left === $current;
        return $this->isNonNullRed($sibling->left) ?
            ($currentIsLeftChild ? TreeRotation::RightLeft : TreeRotation::Right) :
            ($currentIsLeftChild ? TreeRotation::Left : TreeRotation::LeftRight);
    }

    /**
     * @param SortedSetNode|null $node
     * @return self|null
     */
    public function getSibling(?self $node): ?self
    {
        assert($node !== null);
        assert($node === $this->left ^ $node === $this->right);
        return $node === $this->left ? $this->right : $this->left;
    }

    /**
     * @return self
     */
    public function shallowClone(): self
    {
        return new self($this->item, $this->color);
    }

    /**
     * @return void
     */
    public function split4Node(): void
    {
        assert($this->left !== null);
        assert($this->right !== null);
        $this->colorRed();
        $this->left->colorBlack();
        $this->right->colorBlack();
    }

    /**
     * @param TreeRotation $rotation
     * @return self|null
     */
    public function rotate(TreeRotation $rotation): ?self
    {
        switch ($rotation) {
            case TreeRotation::Right:
                $removeRed = $this->left->left;
                assert($removeRed->isRed());
                $removeRed->colorBlack();
                return $this->rotateRight();
            case TreeRotation::Left:
                $removeRed = $this->right->right;
                assert($removeRed->isRed());
                $removeRed->colorBlack();
                return $this->rotateLeft();
            case TreeRotation::RightLeft:
                assert($this->right->left->isRed());
                return $this->rotateRightLeft();
            case TreeRotation::LeftRight:
                assert($this->left->right->isRed());
                return $this->rotateLeftRight();
            /** @noinspection PhpUnusedSwitchBranchInspection */ default:
                trigger_error("rotation tanımlanamadı", E_USER_WARNING);
                return null;
        }
    }

    /**
     * @return self|null
     */
    public function rotateLeft(): ?self
    {
        $child = $this->right;
        $this->right = $child->left;
        $child->left = $this;
        return $child;
    }

    /**
     * @return self|null
     */
    public function rotateLeftRight(): ?self
    {
        $child = $this->left;
        $grandChild = $child->right;

        $this->left = $grandChild->right;
        $grandChild->right = $this;
        $child->right = $grandChild->left;
        $grandChild->left = $child;
        return $grandChild;
    }

    /**
     * @return self|null
     */
    public function rotateRight(): ?self
    {
        $child = $this->left;
        $this->left = $child->right;
        $child->right = $this;
        return $child;
    }

    /**
     * @return self|null
     */
    public function rotateRightLeft(): ?self
    {
        $child = $this->right;
        $grandChild = $child->left;

        $this->right = $grandChild->left;
        $grandChild->left = $this;
        $child->left = $grandChild->right;
        $grandChild->right = $child;
        return $grandChild;
    }

    /**
     * @return void
     */
    public function merge2Nodes(): void
    {
        assert($this->isRed());
        assert($this->left->is2Node());
        assert($this->right->is2Node());

        // Combine two 2-nodes into a 4-node.
        $this->colorBlack();
        $this->left->colorRed();
        $this->right->colorRed();
    }

    /**
     * @param SortedSetNode|null $child
     * @param SortedSetNode|null $newChild
     * @return void
     */
    public function replaceChild(?self $child, ?self $newChild): void
    {
        assert($this->hasChild($child));
#endif

        if ($this->left === $child) {
            $this->left = $newChild;
        } else {
            $this->right = $newChild;
        }
    }



    #endregion methods

    #region utils

    /**
     * @return int
     * @noinspection PhpUnused
     */
    private function getCount(): int
    {
        return 1 + ($this->left?->getCount() ?? 0) + ($this->right?->getCount() ?? 0);
    }

    /**
     * @param SortedSetNode|null $child
     * @return bool
     */
    private function hasChild(?self $child): bool
    {
        return $child === $this->left || $child === $this->right;
    }

    /**
     * @param SortedSetNode|null $child1
     * @param SortedSetNode|null $child2
     * @return bool
     */
    private function hasChildren(?self $child1, ?self $child2): bool
    {
        assert($child1 !== $child2);

        return ($this->left === $child1 && $this->right === $child2)
            || ($this->left === $child2 && $this->right === $child1);
    }

    #endregion utils

    #region statics

    public static function isNonNullBlack(?self $node): bool
    {
        return $node !== null && $node->isBlack();
    }

    public static function isNonNullRed(?self $node): bool
    {
        return $node !== null && $node->isRed();
    }

    public static function isNullOrBlack(?self $node): bool
    {
        return $node === null || $node->isBlack();
    }

    #endregion statics

}