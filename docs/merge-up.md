# Merging `2.7.x` up into `2.8.x`

`2.7.x` tracks the installed libraries (`htdocs/xoops_lib/vendor`) and its Composer manifest (`htdocs/xoops_lib/composer.dist.json`, `composer.dist.lock`). `2.8.x` tracks neither: the manifest is `composer.json` at the repository root and the libraries are installed, not committed. A plain `git merge` therefore brings 2.7 library files back into the 2.8 branch. This page is the procedure that keeps them out.

## Procedure

Use Git 2.56 or newer. The procedure was tested with that version, and it depends on `-X no-renames`, which the default merge strategy of older Git versions is documented to ignore.

Work on a new branch in a second worktree. A new worktree has no installed `vendor` folder, which the merge needs, and a new branch works even when your main checkout is on `2.8.x`:

```
git worktree add -b merge-up ../xoops-merge-up 2.8.x
cd ../xoops-merge-up
```

See which dependencies 2.7 changed since the last merge-up. You need this list in step 4. The first command shows changed requirements. The second shows every package whose locked version changed, which includes updates inside an unchanged requirement:

```
git diff 2.8.x...2.7.x -- htdocs/xoops_lib/composer.dist.json
git diff -U1 2.8.x...2.7.x -- htdocs/xoops_lib/composer.dist.lock | grep -E '^[-+ ] {12}"(name|version)":'
```

For two libraries the 2.7 change does not arrive with `composer update`, so save what 2.7 changed in their files before step 2 deletes them. An empty patch file means there is nothing to carry over.

```
git diff 2.8.x...2.7.x -- htdocs/xoops_lib/vendor/xoops/xmf htdocs/xoops_lib/vendor/xoops/smartyextensions > ../libraries-from-2.7.patch
```

- `xoops/xmf` is kept as source under `packages/xmf` on 2.8: port its part of the patch by hand in step 4.
- `xoops/smartyextensions` comes from Packagist, but 2.8 is on its 2.x line and 2.7 on 1.x, so a 1.x update on 2.7 changes nothing on 2.8. Compare its part of the patch with the 2.x release that 2.8 locks. If the fix is missing there, it goes into the library first (a pull request against the 2.x line, then a release), and step 4 requires that release. The merge-up is not finished before that.

Then:

```
# 1. merge with rename detection off, and stop before the commit
git merge --no-ff --no-commit -X no-renames 2.7.x

# 2. drop every library file and both 2.7 manifests, from the index and from disk
git rm -r -f -q --ignore-unmatch htdocs/xoops_lib/vendor htdocs/xoops_lib/composer.dist.json htdocs/xoops_lib/composer.dist.lock

# 3. resolve the remaining conflicts by hand, as in any merge

# 4. repeat the 2.7 dependency changes in the root manifest and lock, one package at a time
composer install
composer update <package> --with-all-dependencies
git add composer.json composer.lock
#    for xoops/xmf: port the change into packages/xmf by hand
#    (from the patch you saved), run "composer reinstall xoops/xmf", and add the files

# 5. check, then commit
git ls-files htdocs/xoops_lib/vendor | wc -l          # must print 0
git ls-files 'htdocs/xoops_lib/composer.*'            # must print nothing
git diff --cached --name-status HEAD -- packages      # must print nothing you did not intend
git commit
```

A 2.7 change that needs no counterpart on 2.8 (a Smarty 4 update, for example) ends at step 2: there is nothing to repeat in step 4.

Bring the branch into `2.8.x` with a merge commit or a fast-forward, never with a squash or a rebase: open a pull request and choose "Create a merge commit", or push `merge-up:2.8.x` where a direct push is allowed. Then go back to your main checkout, bring your local `2.8.x` up to date, and remove the worktree and the branch from there. `git branch -d` refuses while your `2.8.x` does not contain the merge:

```
cd <your main checkout>
git switch 2.8.x
git pull --ff-only
git worktree remove ../xoops-merge-up
git branch -d merge-up
```

## Why each part is there

Each row was observed in a test merge of the real 2.7 branch into a 2.8 tree (Git 2.56).

| Part | What happens without it |
| --- | --- |
| `-X no-renames` | Git pairs deleted 2.7 library files with similar files elsewhere in the 2.8 tree. A change to `vendor/xoops/xmf/src/Request.php` on 2.7 was applied to `packages/xmf/src/Request.php` without a conflict. A new 2.7 file under `vendor/phpmailer` was offered to a module that carries its own copy of PHPMailer. A new 2.7 folder under `vendor/xoops/xmf/src` removed the 12 other files of the folder with the same name in `packages/xmf/src`, with no message about them. |
| `--no-commit` | A merge without conflicts commits at once. When 2.7 only added library files, that commit tracks them, and step 2 becomes a second commit on top of it. |
| Step 2 on every merge | Library files that 2.7 changed come back as "deleted by us" conflicts, and library files that 2.7 added are merged in without a conflict and are tracked again. This repeats with every 2.7 library update, not only on the first merge. One week of 2.7 work brought 31 changed and 104 new library files. |
| `-f`, not `--cached` | `--cached` leaves the two 2.7 manifests on disk as untracked files, and the next merge-up stops with "untracked working tree files would be overwritten". |
| A checkout without `vendor` | `vendor` is ignored, so Git overwrites installed library files with the 2.7 versions during the merge and says nothing. Step 2 then deletes exactly those files. `composer install` does not put them back, because Composer still counts the package as installed. If you merged in a checkout with an installed `vendor`, delete `htdocs/xoops_lib/vendor` and run `composer install` afterwards. |
| The lock in the dependency list | An update inside an unchanged requirement changes only the 2.7 lock and library files. The manifest diff is empty, step 2 removes the files, and nothing would tell you to update the package on 2.8. The list reads version lines, so it would miss a branch dependency (`dev-*`) that moved to a newer commit; the 2.7 lock has never held one. |
| The diff of the two in-tree libraries | 2.8 carries its own, newer source of these libraries, so a 2.7 fix to them has no package version to update to. Without the saved patch, step 2 discards the fix and every check still passes. The week tested had 21 such files. |
| The `packages` check | It shows exactly what you ported, and nothing else may be there: it is the last look for a 2.7 library change that reached the in-tree packages by another route. |
| A merge commit, not a squash | A squashed merge-up has one parent. Git then no longer knows that 2.7 was merged, and the next merge-up brings every 2.7 commit again. |

With rename detection off, a file that 2.8 moved and 2.7 changed shows up as a "deleted by us" conflict instead of being followed to its new place. Carry that change over by hand. A conflict that somebody reads is the safer of the two outcomes.

## What CI checks

`ci.yml` fails the branch when a file under `htdocs/xoops_lib/vendor` is tracked, or when `htdocs/xoops_lib` holds a Composer manifest. Both checks fail on a merge that skipped step 2.

## Fixes that belong on more than one branch

Make the fix on the oldest branch where it is safe and merge up. When the branches are too far apart to merge, port it with `git cherry-pick -x` and run the same regression test on every branch the fix claims to cover.
