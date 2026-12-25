# LinkedList

`LinkedList` — doubly linked list with fast head/tail insert and remove.

Choose it over `ArrayList` when your access pattern is dominated by
push/pop at both ends. Random access by index is O(n) on `LinkedList`
and amortized O(1) on `ArrayList`.

`toArray()` emits index order, same as `foreach`.
