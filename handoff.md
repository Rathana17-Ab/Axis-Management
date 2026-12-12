# Handoff

Written for: a new Claude session (or developer) picking this project up. Updated 12 Dec 2026 (end of the session that followed the 11 Dec one).

## Where things stand

- Laravel 13 / PHP 8.6 / Pest / Vite / Tailwind. Branch `main`. Local: `php artisan serve` (WAMP PHP at `C:\wamp64\bin\php\php-8.6.0\php.exe`), `QUEUE_CONNECTION=sync`. Live: Ubuntu DigitalOcean droplet, Apache as `www-data`, `/var/www/html/Axis-Management`, `QUEUE_CONNECTION=database`.
- Last commit: `da1c283` "upadate new feature for it" (made by the user during this session). It holds the permission rework, `IssueFixed`, both new migrations, the main task auto-status, the main task "last update", the report period picker and most of the other work below.
- **Uncommitted right now** (run `git status` to confirm): `app/Http/Resources/ModuleResource.php`, `public/js/axis-select.js`, `public/js/axis-workspace.js`, `resources/css/axis-sales-theme.css`, `resources/views/axis/drawers/dev-issue.blade.php`, and `public/build` (`manifest.json`, a replaced CSS asset: old one deleted, new `app-B_yJKUS4.css` untracked). That is: product-card "last update", the searchable dropdowns, and the Product / Main task / Task pickers on the bug icon. Also `git status` lists ` m Axis-Management` (a nested directory shown as modified content); I did not look into it, check what it is before committing.
- Tests: `php artisan test --compact` gives **481 passed, 0 failed** (2253 assertions). Pint passes. Run `vendor/bin/pint --dirty --format agent` after PHP edits and `npm run build` after CSS or new Tailwind classes (a class used only in `public/js` is not in the stylesheet until you rebuild; this bit us once with `items-end`). The app serves `public/build`; hard refresh with Ctrl+F5.
- **Nothing from the 10-12 Dec sessions was clicked through in a real browser.** It was verified by the test suite, `node --check` on the JS and small node checks only. See "Check in a browser first".

## What was done this session (12 Dec)

1. **Main task status follows its tasks.** Finished when every task is Finished; Not yet started when none has started; otherwise Processing; no tasks = left alone. `MainTask::syncStatusFromTasks()` replaced `finishWhenAllTasksFinished()`. `ProjectTask` model events (`saved`, `deleted`) call it for the current main task and, when a task moves, the old one. This covers create, import, edit, timer, delete. The manual status dropdown on the card stays (user chose this); the next task change recalculates it. JS: `syncMainTaskStatusFromTask` (server value) and `syncMainTaskStatusLocally` (same rule on the client, used after delete/import) update the board with no reload.
2. **Main task drawers relabelled**: "Team" is now "Assignee" and "Lead" is now "Assigned by" in create, edit and view drawers. Labels only; the fields were already `assigned_to_id` / `assigned_by_id`.
3. **"last update: 11 Dec 2026 5:00PM" under the progress ring** on main task cards and product cards (small, muted, right-aligned column). Main task: `MainTaskResource.updatedAt` = newest of the main task and its tasks (`MainTask::lastActivityAt()`, the board query uses `withMax('tasks','updated_at')`). Product: `ModuleResource.updatedAt` (product + its tasks) combined in JS with its main tasks' `updatedAt`. Server sends UTC ISO; the browser formats it in local time (`formatLastUpdate`). The project cards on the dashboard do **not** have it.
4. **Report drawer**: "Date From" / "Date To" are now one "Report period" range picker (shared `x-axis.date-range-field`, which got optional `start-label` / `end-label` props, defaults unchanged). The two hidden inputs keep the ids `rep-modal-date-from` / `rep-modal-date-to`; `refreshReportDateRange()` redraws the button after code sets them.
5. **Reports search** matches broadly: type, recipient, handler, product, summary, blocker, hours, all dates in several formats and weekday, and every text in `content_json` (roles, test case codes and names). Every typed word must match somewhere (`reportMatchesSearch`). Client-side only.
6. **"Add page / reference"** in the report builder no longer uses the browser `prompt()`: an inline form (code + page name, Add / Cancel / Esc) opens under the button (`promptAddSubItem`, `submitReportSubItem`, `cancelReportSubItem`, state `reportSubItemDraft`).
7. **Searchable dropdowns**: `axis-select.js` supports opt-in `data-searchable` (search box at the top of the themed menu, every word must match, "Nothing matches" note). Used on `did-pick-product`, `did-pick-main-task`, `did-pick-task`. Other selects are unchanged.
8. **Bug icon note drawer** now shows Product / Main task / Task pickers (`showIssuePicker`), preselected to the task clicked; before, they only showed from Issues > Add issue. The Main task picker starts on the open task's main task. Closing the drawer restores the product the page behind was on (`issueDrawerOriginProjectId`, listens to `axis-drawer:closed`). This was a misunderstanding first (the user was asked, picked "searchable", then clarified they wanted the pickers on the bug icon); both are now in.

## Who can do what (decided 11 Dec; read before touching permissions)

Two kinds of people: **leaders** (position Leader) and **members** (everyone else). `User::canAssignTasks()` = leader, or a role with `records.manage_all`, or a role with the `tasks.assign` permission ("planner").

| Area | Leader / planner | Member (no role) | Member with an assigned role |
|---|---|---|---|
| Tasks and main tasks: create, import, edit (incl. assignee, dates), delete, timer | yes | **yes, all of them** | only if the role has Manage all records / Assign tasks |
| Products: add, edit, delete | planner: add; leader: edit/delete/reorder | no | no |
| Projects, team directory | leader only | no | no |
| Daily Plan | save/send everything, plan for others | add, edit, delete and send **only their own rows** | same |
| Reports: edit, delete, send to Telegram | any report (leader) | only reports they filed or filed under their name (`handler_name`) | same |
| Issue notes: add, write the fix, change status, delete | any | any (anyone who can see the task) | via task gate |

Why: members do the real work (import old tasks, post the Daily Plan); only leaders/planners plan other people's work and manage products. History: first built "members only touch their own tasks", then the user asked for full task/main-task CRUD and Daily Plan posting, so those limits were removed.

Where it lives:
- `User::canAssignTasks()`; `Controller::authorizeTaskEditing()` (blocks only a role-holder without planner rights) and `authorizeTaskAssigning()` (planners only; used by `ModuleController::store`).
- `AuthServiceProvider`: gate `update-record`. A `ProjectTask` is open to role-less members; `CtoReport` keeps its old rule; anything else needs planner rights or a share. `view-record` unchanged.
- `CtoReport::isEditableBy()` (leader, author `user_id`, or `handler_name` equals the user's name). `CtoReportController::sendToTelegram` calls `authorizeReportEdit`.
- `DailyPlanController::update` filters a member's rows to their own; `send` refuses another person's `item_id` for a member.
- `AxisWorkspaceController::workspace()` computes the UI flags: `canEditTaskList`, `canAddMainTasks`, `canAddModules`, `canManageTasks`, `canAddOwnTask`, `canPlanOwn`. JS counterparts in `public/js/axis-workspace.js`.
- Permission `tasks.assign` in `WorkspacePermission`; migration `2026_12_11_120000_add_tasks_assign_permission.php` grants it to every role that had `records.manage_all`.

## Notifications

- Channels: in-app bell (database), Telegram message to the person (once linked), email (if they have an address). All queued: `AxisNotification` base (`ShouldQueue`, `tries = 1`, subclasses only define `summary()`), channels in `via()`.
- Events: `TaskAssigned` (assignee, unless self-assigned; on create, import, assignee change), `IssueAdded` (task assignee and assigner, not the author), `IssueFixed` (person who logged the issue, when someone else writes a fix or sets Resolved), `ReportFiled` (other leaders), `DailyPlanPosted` (people in the plan, whole-day sends), `TaskDeadlineReminder` (due today / tomorrow / overdue since yesterday; daily 08:00 via `notifications:deadlines`).
- Telegram linking: Profile > "Telegram notifications" > "Connect Telegram" gives a one-time code/link; the person presses Start; `telegram:link` (scheduled every minute, also called while the page polls) reads `getUpdates` and saves `users.telegram_chat_id`. Classes: `TelegramLinker`, `TelegramChannel`, `App\Support\TelegramBot::client()` (never log the token, it is in the URL). Side effect: `telegram:link` acknowledges bot updates, so `telegram:check` shows fewer recent chats.
- API: `NotificationController` (list + unread count, read one, read all, Telegram link status/code/check/unlink); routes `admin.api.notifications.*` and `admin.api.telegram-link.*`, listed in `API_ROUTES` in `AxisWorkspaceController`.
- Issue authors: `task_issue_notes.author_id`. Older notes only have `author_name`, so `TaskIssueNote::authorUser()` falls back to a name lookup (two people with the same name could confuse it).
- UI: bell with unread badge in `resources/views/axis/partials/header.blade.php` (`.axis-notification-badge`), polls every 30s.
- To add a notification: subclass `AxisNotification`, then `$user->notify(new X(...))` where the event happens.

## Other changes from earlier sessions (still true)

- Import: "Actual Time" column (`act_seconds`), fuzzy header matching, value-based column inference (`ProjectTaskCsvImporter`). Task edit drawer has an editable Actual time field.
- Daily Plan Tasks-tab preview and report lines include Assigned by, Priority, Due, Description. Daily Plan preview is separate from Save & send and editable; Telegram report format is greeting, `Dept team on dd-Mon-yyyy`, numbered people, `• Product : name`, indented sub tasks; plan rows open a read-only **Plan details** drawer (`daily-plan-detail.blade.php`, hooks `data-dp-detail`).
- Product -> Main Task -> tasks flow (a task must belong to a main task; `ProjectTask::creating` throws otherwise). New project drawer uses `x-axis.date-range-field`. Set Up stays highlighted on Projects/Products (`NAV_PARENT`). Glow accents on overall cards, Reports KPI cards, task-detail tiles. Report drawer button says "Save report" / "Save changes". Issues status filter; Inter font; Midnight theme audited.
- `SendDailyPlanToTelegram` fails clearly if its queued item was deleted. `AxisAPI.send` has a 30s timeout (120s for uploads).

## Files touched this session (12 Dec)

- Created: none (new test cases were added to existing files).
- Deleted: none (only replaced `public/build` CSS assets).
- Modified, now in commit `da1c283`: `app/Models/MainTask.php`, `app/Models/ProjectTask.php`, `app/Http/Controllers/ProjectTaskController.php`, `app/Http/Resources/MainTaskResource.php`, `app/Http/Controllers/AxisWorkspaceController.php` (`withMax`), `resources/views/axis/drawers/main-task-{create,edit,view}.blade.php`, `resources/views/axis/drawers/report.blade.php`, `resources/views/components/axis/date-range-field.blade.php`, `public/js/axis-workspace.js`, `tests/Feature/Http/Controllers/{ProjectTaskControllerTest,MainTaskControllerTest}.php` (new tests: first task starts -> Processing, reset -> Not yet started, last update picks newest of main task and its tasks).
- Modified, **not committed**: `app/Http/Resources/ModuleResource.php`, `public/js/axis-select.js`, `public/js/axis-workspace.js`, `resources/css/axis-sales-theme.css`, `resources/views/axis/drawers/dev-issue.blade.php`, `public/build/*`.
- No new tests for the JS-only items (reports search, inline page form, searchable dropdowns, bug-icon pickers, product last update); there is no JS test setup.

## One-time setup on the live server (not done yet, as far as known)

1. `git pull`, `composer install --no-dev` if needed, `npm run build` (or deploy `public/build`).
2. `php artisan migrate --force` (notifications table, `telegram_chat_id`, `tasks.assign`, `author_id`).
3. The server had **no crontab**. Add: `* * * * * cd /var/www/html/Axis-Management && php artisan schedule:run >> /dev/null 2>&1` (deadline reminders and Telegram linking need it). Locally use `php artisan schedule:work`.
4. Queue worker: Supervisor steps were given to the user, but they have not confirmed `supervisorctl status` shows RUNNING. Notifications and Telegram sends do nothing without a worker on the live server.
5. `php artisan config:clear` and `php artisan queue:restart` after any `.env` change (the live Telegram group id must match: Daily Plan group `-1005846966679`, old team group `-1005616886918`; supergroup ids start with `-100`).
6. Email goes through whatever mail driver `.env` has; check it is not `log`.

## Telegram facts

- Two destinations only: `TELEGRAM_DAILY_PLAN_CHAT_ID` and optional `TELEGRAM_REPORT_CHAT_ID` (falls back to the Daily Plan id). One send goes to one group. Env names are case-sensitive; `php artisan serve` keeps old values until restarted.
- Upgrading a basic group to a supergroup changes its id. `php artisan telegram:check` lists chats from recent updates (never print the token).

## What works and what is unverified

- Works (by tests): all 481 tests, including the permission rules, notifications, main task auto-status in every path (update, delete, store), last-update calculation.
- Unverified in a browser (JS and CSS only, nothing was seen on screen): main task and product "last update" placement and alignment, ring size (kept at 56px), report period picker, reports search, inline page/reference form (Esc must not close the whole report drawer), searchable dropdown (clicking the search box, typing a space), bug-icon pickers and product restore on close, relabelled main task drawers, the bell in all four themes, Profile Telegram card, member views.
- Not done: nothing is known to be broken; the items above are simply unchecked.

## Known issues and open questions

- The sync indicator in the header may flicker when notifications are marked read or Telegram linking polls (every 5s while connecting).
- Members see the issue Delete button (deletion allowed for anyone who can see the task).
- Main task status: the manual dropdown is overridden by the next task change. If the user wants it read-only, that was offered and declined.
- Product "last update" is not refreshed while staying on the products page (current when the page loads or you return).
- The searchable menu shows its search box even for lists of one or two items.
- Task-drawer assignee/date locks from an earlier step no longer trigger (harmless leftovers in `openTaskEdit` and the create-task hook).
- Unanswered user questions: add a "Support ends" (`maint_end`) field to the product forms or remove the card (display-only now); where product defaults "Axis Core Suite" / "(Axis Client)" in `ModuleController::store` (lines ~56-58) should come from; sending to more than one Telegram group; whether the dashboard Project cards should also show "last update".
- Audit leftovers (Low, untouched): unused JS functions (`openModuleDetails`, `fetchDailyPlanReportText`, `scrollDashboardCards`, `renderDashboardTeam`, `peopleOnProjects`, `persistNewTask`, `toggleTaskIssueDrawer`, `toggleMemberLoginStatus`, `openTeamMemberPasswordReset`, `setDashboard*`), unused CSS (`.axis-overall__label`, `__hint`, `__value--warn`), `User::isDeveloper`, `teams.update` and `work-queues.update` have no UI or tests. Excel time cells import wrongly in the Actual Time column.

## Check in a browser first

1. Main Tasks board: change a task's status and watch the card status and "last update" change without reload; create, import and delete a task; check the text sits right-aligned under the ring and long titles still truncate sensibly. Same for a product card on the Products Cards view.
2. Bug icon on a task: the three pickers start on that task; switch product/main task/task, save a note, close the drawer, the page is still on the original product. Type in each picker's search box.
3. Reports: New report > Report period picker (default week, edit an old report, paste Telegram text); search a test case code, a month name and a weekday; "Add page / reference" inline form and Esc.
4. As a non-leader (no role): add/edit/import/delete a task and main task; Daily Plan own rows only; edit your own report but not another person's.
5. As a leader: assign a task to a member, check the member's bell, Telegram (after linking) and email.
6. Bell and badge in dark, light, mint and midnight themes. Earlier unchecked: Daily Plan Preview on an unsaved plan; Midnight theme Team/Reports pages.

## Next steps

1. Walk through "Check in a browser first" and fix what shows up.
2. Commit the uncommitted work (ask the user; do not commit unprompted); first find out what the ` m Axis-Management` entry in `git status` is.
3. Live server setup above; confirm the queue worker and cron are running.
4. Get the user's answers to the open questions.

## Project rules to keep following (CLAUDE.md)

- Change only what is asked; keep existing behaviour, routes, filters and permissions. No documentation files unless asked.
- Add or update tests for logic changes; never claim something was tested if it was not. Use `php artisan make:` commands. Do not change dependencies without approval.
- Reuse existing components (`x-axis.drawer`, `x-axis.date-range-field`, etc.); keep the AXIS look: dark navy, cyan/blue interactive, green success, amber warning, red destructive; no gradient/glow overload.
- Never print or send `.env` secrets (bot token).
- When a request is ambiguous, ask once before building (two misreads this session cost rework: the ring size and the bug-icon dropdowns).

## Tooling notes

- Shell is Git Bash on Windows; there is **no Python**. Use node scripts (write to a temp file with a quoted heredoc and run with `node`; inline `node -e` breaks on template literals with backticks) or the Edit tool for multi-line edits.
- For UI checks without a browser: a temporary Pest test that dumps page HTML, plus `puppeteer-core` driving Chrome at `C:/Program Files/Google/Chrome/Application/chrome.exe`. Delete the temporary test afterwards.
