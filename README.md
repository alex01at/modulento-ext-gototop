# Go to top

A free addon for [Modulento](https://github.com/alex01at/modulento): a button
on every public page that takes visitors back to the top.

Everything about it is set under **Administration → System → Go to top**, with
a live preview:

- **Position**: bottom right, bottom centre, bottom left, or halfway up on
  either side; the distance to the edge; how far someone has to scroll before
  it appears; whether phones show it
- **Shape and size**: circle, rounded, square, tall pill, hexagon or only the
  arrow; four arrows
- **Colours**: those of the theme, or your own for background, arrow, border
  and for pointing at it; opacity and shadow

It works with every theme, by keyboard, and does not animate for visitors who
asked their system for less motion. It sets no cookie, stores nothing about
visitors and loads nothing from elsewhere.

Needs Modulento 1.7.0 or later.

## Running its tests

```
MODULENTO_CORE=/path/to/modulento php tests/run.php
```

## Licence

GPL-3.0-or-later, see `LICENSE`.
