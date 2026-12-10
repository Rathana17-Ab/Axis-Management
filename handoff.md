# Handoff

Written for: you, or a new Claude session picking this project up. Dated 10 Dec 2026.

## Where things stand

- Branch `main`. Some work is already committed (latest: "update overall of system"). Uncommitted right now: the Products overall cards change (`resources/views/axis/pages/modules.blade.php`, `public/js/axis-workspace.js`, `resources/css/axis-sales-theme.css`, `resources/css/axis-midnight-theme.css`) and the rebuilt `public/build/` files. Run `git status` to confirm.
- Run `npm run build` after any CSS/JS change. The app serves `public/build`, so a stale build shows old styles (hard refresh with Ctrl+Shift+R too).
- Tests: `php artisan test --compact` gives 435 passed and 1 failed. The failure is `Tests\Feature\View\Components\AxisDrawerTest` ("renders every workspace drawer on the shared component"). It was already failing before this work and is not fixed.
- Pint: run `vendor/bin/pint --dirty --format agent` after PHP edits.

## What was done in the latest sessions

- **Daily Plan**
  - Preview is separate from Save & send. It builds from the plans or tasks on screen (follows the Plans/Tasks tab), needs no save first, and is editable. Edits are kept while the plan is unchanged and are posted as typed (Save & send and Send again use them too).
  - Empty plan: the box stays empty and only shows the sample layout as a placeholder.
  - Telegram report format: greeting, then `Dept team on dd-Mon-yyyy` on the very next line, blank line, numbered people, `• Product : name`, sub tasks indented two spaces (`  - sub`).
  - Clicking a plan row opens a read-only **Plan details** drawer (Product, Department, People, Sub tasks) with an Edit button and a Preview button (previews and sends that one plan). New files: `resources/views/axis/drawers/daily-plan-detail.blade.php`. Its hooks use `data-dp-detail` (the name `data-dp-view` is already used by the Plans/Tasks tab switch).
  - "Other task" link no longer also opens the plan details.
  - Preview icon is a document with a small magnifier (built from two Font Awesome free icons).
- **Main Task flow**
  - There is no whole-product task list any more. Product, then Main Task, then that main task's tasks. Opening a product always goes to Main Task. A task with no main task opens "Tasks without a main task". Code: `openProjectTaskList` now calls `jumpToProduct`; `openTaskContext`, `openLooseTasks`, `looseTaskView` in `public/js/axis-workspace.js`.
  - A main task is marked Finished automatically when all its tasks are Finished (on task update and on task delete). Server: `MainTask::finishWhenAllTasksFinished()`, called from `ProjectTaskController`. It does not move back to Processing if a task is reopened.
  - Header **Timer** pill was removed completely.
- **Issues (Reports page)**: status filter (All / Open / Investigating / Fixed). Add issue form now has Product, Main task, Task; the two text fields are text areas.
- **Products page**: the four overall figures are now four separate cards.
- **Team on cards**: one grey person icon with "+N" (N = everyone except the first person).
- **Font**: the UI is set to Inter (system fonts as fallback). Telegram text and timers use JetBrains Mono.
- **Midnight (purple) theme**: audited against the dark theme. Layout, sizes and hidden states now match; only colours differ. A scripted comparison found 0 layout differences across 9 pages and all drawers (with sample data). Not covered: pop-up menus, drawers filled with real data, Mint/Light.

## Things worth checking when you are back

None of the latest changes were clicked through in a real browser. Everything was tested with headless Chrome plus the test suite.
- Daily Plan: Preview on an unsaved plan, then Send; Preview from a plan's details drawer; the empty Preview box.
- Main Task: finish the last task of a main task and watch the status change on the board; open a product from the header, search, Set Up, product cards.
- Add issue: the Main task dropdown narrows the Task list.
- Midnight theme: Team page, Reports page, drawers with real data.

## Project rules to keep following (from CLAUDE.md)

- Change only what is asked; keep existing behaviour, routes, filters and permissions.
- No documentation files unless asked (this one was asked for).
- Add or update tests for logic changes; never claim something was tested if it was not.
- Reuse existing components (`x-axis.drawer`, etc.); keep the AXIS look: dark navy, cyan/blue interactive, green success, amber warning, red destructive.

## Tooling notes

- Shell is Git Bash on Windows; there is no Python. Use node scripts or the editor tools for multi-line edits.
- Handy for checking UI without a browser: a temporary Pest test that dumps the page HTML, then `puppeteer-core` driving Chrome at `C:/Program Files/Google/Chrome/Application/chrome.exe`. Delete the temporary test afterwards.
