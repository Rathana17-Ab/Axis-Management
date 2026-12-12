# Handoff

Written for: a new Claude session (or developer) picking this project up. Dated 11 Dec 2026.

## Where things stand

- Laravel 13 / PHP 8.6 / Pest / Vite / Tailwind. Branch `main`. Local: `php artisan serve` (WAMP PHP at `C:\wamp64\bin\php\php-8.6.0\php.exe`), `QUEUE_CONNECTION=sync`. Live: Ubuntu DigitalOcean droplet, Apache as `www-data`, `/var/www/html/Axis-Management`, `QUEUE_CONNECTION=database`.
- Last commit: "Update new feature of notification" (the notification base classes). **Everything listed under "Uncommitted" below was not committed when this file was written.** Run `git status` to confirm.
- Tests: `php artisan test --compact` gives **478 passed, 0 failed** (2246 assertions). The old `AxisDrawerTest` failure is gone (the test list no longer includes `drawer-profile-edit`).
- Pint passes. Run `vendor/bin/pint --dirty --format agent` after PHP edits and `npm run build` after CSS/JS edits (the app serves `public/build`; hard refresh with Ctrl+F5).
- **Nothing from the 10-11 Dec sessions was clicked through in a real browser.** It was verified by the test suite only. See "Check in a browser first".

## Who can do what (decided this session; read before touching permissions)

Two kinds of people: **leaders** (position Leader) and **members** (everyone else). `User::canAssignTasks()` = leader, or a role with `records.manage_all`, or a role with the new `tasks.assign` permission ("planner").

| Area | Leader / planner | Member (no role) | Member with an assigned role |
|---|---|---|---|
| Tasks and main tasks: create, import, edit (incl. assignee, dates), delete, timer | yes | **yes, all of them** | only if the role has Manage all records / Assign tasks |
| Products: add, edit, delete | planner: add; leader: edit/delete/reorder | no | no |
| Projects, team directory | leader only | no | no |
| Daily Plan | save/send everything, plan for others | add, edit, delete and send **only their own rows** (assigned to themselves) | same |
| Reports: edit, delete, send to Telegram | any report (leader) | only reports they filed or filed under their name (`handler_name`) | same |
| Issue notes: add, write the fix, change status, delete | any | any (anyone who can see the task) | via task gate |

Why: the user wants members to do the real work (they mostly import old tasks and post the Daily Plan) while only leaders/planners plan other people's work and manage products. History: first built "members only touch their own tasks", then the user asked for full task/main-task CRUD and Daily Plan posting, so those limits were removed.

Where it lives:
- `User::canAssignTasks()`; `Controller::authorizeTaskEditing()` (tasks/main tasks: blocks only a role-holder without planner rights) and `authorizeTaskAssigning()` (planners only; used by `ModuleController::store`).
- `AuthServiceProvider`: gate `update-record`. A `ProjectTask` is open to role-less members; `CtoReport` keeps its old rule; anything else needs planner rights or a share. `view-record` is unchanged (role-less members can see everything).
- `CtoReport::isEditableBy()` (leader, author `user_id`, or `handler_name` equals the user's name). `CtoReportController::sendToTelegram` now calls `authorizeReportEdit`.
- `DailyPlanController::update` filters a member's submitted rows to their own and only replaces their own rows; `send` refuses another person's `item_id` for a member.
- `AxisWorkspaceController::workspace()` computes the UI flags: `canEditTaskList` (tasks/main tasks), `canAddMainTasks`, `canAddModules` (planner), `canManageTasks` (planner, Daily Plan), `canAddOwnTask`, `canPlanOwn`. JS: `canEditTaskList`, `canCreateTask`, `canWorkOnTask(task)`, `canPlanOwn`, `canEditPlanRowOf(userId)` in `public/js/axis-workspace.js`.
- New permission `tasks.assign` ("Assign tasks and manage planning") in `WorkspacePermission`; migration `2026_12_11_120000_add_tasks_assign_permission.php` adds the row and grants it to every role that already had `records.manage_all`.

## Notifications (new this session)

- Channels: in-app bell (database), Telegram message to the person, email. All queued (`AxisNotification` base, `ShouldQueue`, `tries = 1`).
- Events and recipients: `TaskAssigned` (the assignee, unless self-assigned; on create, import, and assignee change), `IssueAdded` (task assignee and assigner, not the author), `IssueFixed` (the person who logged the issue, when someone else writes a fix or sets Resolved), `ReportFiled` (other leaders), `DailyPlanPosted` (people in the plan, on whole-day sends), `TaskDeadlineReminder` (due today, due tomorrow, overdue since yesterday; daily 08:00 via `notifications:deadlines`).
- Telegram linking: Profile page card "Telegram notifications" -> "Connect Telegram" gives a one-time code/link; the person presses Start; `telegram:link` (scheduled every minute, also called while the page polls) reads `getUpdates` and saves `users.telegram_chat_id`. `TelegramLinker`, `TelegramChannel`, `App\Support\TelegramBot::client()` (shared HTTP client; never log the token, it is in the URL).
- Side effect: `telegram:link` acknowledges bot updates, so `telegram:check` shows fewer recent chats.
- API: `NotificationController` (list + unread count, read one, read all, Telegram link status/code/check/unlink). Routes `admin.api.notifications.*` and `admin.api.telegram-link.*`, listed in `API_ROUTES` in `AxisWorkspaceController`.
- Issue authors: new `task_issue_notes.author_id`. Older notes only have `author_name`, so `TaskIssueNote::authorUser()` falls back to a name lookup (two people with the same name could confuse it).
- UI: bell with unread badge in `resources/views/axis/partials/header.blade.php` (badge is a sibling of the button, class `.axis-notification-badge` in `axis-sales-theme.css`, fixed colours so every theme reads it). Polls every 30s.

## Other changes from the 10-11 Dec sessions

- Import: "Actual Time" column (saved to `act_seconds`), fuzzy header matching, value-based column inference (`ProjectTaskCsvImporter`). Task edit drawer has an editable Actual time field; `act_seconds` accepted by `UpdateProjectTaskRequest`, `ProjectTask::setLoggedSeconds()`.
- Daily Plan Tasks-tab preview and report lines now include Assigned by, Priority, Due, Description (`DailyPlan::reportLines` and `buildDailyPlanReportPreview`).
- New project drawer uses the shared `x-axis.date-range-field`. Set Up stays highlighted on Projects/Products pages (`NAV_PARENT`). "Back to Set Up" links; products page defaults to the first project. Glow accents on overall cards, Reports KPI cards, task-detail tiles. Set Up tab click targets are bigger and the inner scrollbar is hidden. Report drawer button says "Save report" (new) / "Save changes" (edit), no Telegram icon.
- `SendDailyPlanToTelegram` fails clearly if its queued item was deleted. `AxisAPI.send` has a 30s timeout (120s for uploads).
- Earlier sessions (still true): Daily Plan preview is separate from Save & send and editable; the Telegram report format is greeting, `Dept team on dd-Mon-yyyy`, numbered people, `• Product : name`, indented sub tasks; plan rows open a read-only **Plan details** drawer (`daily-plan-detail.blade.php`, hooks use `data-dp-detail`); Product -> Main Task -> tasks flow (no whole-product task list); a main task finishes automatically when all its tasks finish (`MainTask::finishWhenAllTasksFinished()`); Issues status filter; Inter font; Midnight theme audited against dark.

## Files

- Created: `app/Notifications/{AxisNotification,TaskAssigned,IssueAdded,IssueFixed,ReportFiled,DailyPlanPosted,TaskDeadlineReminder}.php`, `app/Notifications/Channels/TelegramChannel.php`, `app/Services/TelegramLinker.php`, `app/Support/TelegramBot.php`, `app/Http/Controllers/NotificationController.php`, `app/Console/Commands/{SyncTelegramLinks,NotifyTaskDeadlines}.php`, `tests/Feature/NotificationsTest.php`, migrations `create_notifications_table`, `add_telegram_chat_id_to_users_table`, `add_tasks_assign_permission`, `add_author_id_to_task_issue_notes_table`.
- Modified (main ones): `AxisWorkspaceController`, `Controller`, `ProjectTaskController`, `MainTaskController`, `ModuleController`, `DailyPlanController`, `CtoReportController`, `TaskIssueNoteController`, `AuthServiceProvider`, `User`, `CtoReport`, `TaskIssueNote`, `WorkspacePermission`, `routes/web.php`, `routes/console.php`, `public/js/axis-workspace.js`, `resources/css/axis-sales-theme.css`, header/profile/daily-plan/task-detail/module-details/reports blades, and the matching tests. Tests whose old expectations ("any member can ...") were changed to the rules above; none were deleted.
- Deleted: none.

## One-time setup on the live server (not done yet, as far as known)

1. `git pull`, `composer install --no-dev` if needed, `npm run build` (or deploy `public/build`).
2. `php artisan migrate --force` (notifications table, `telegram_chat_id`, `tasks.assign`, `author_id`).
3. The server had **no crontab**. Add: `* * * * * cd /var/www/html/Axis-Management && php artisan schedule:run >> /dev/null 2>&1` (needed for deadline reminders and Telegram linking). Locally use `php artisan schedule:work`.
4. Queue worker: Supervisor steps were given to the user, but they have not confirmed `supervisorctl status` shows RUNNING. Notifications and Telegram sends do nothing without a worker on the live server.
5. `php artisan config:clear` and `php artisan queue:restart` after any `.env` change (the user changed the Telegram group id; the live value must match: Daily Plan group is `-1005846966679`, old team group `-1005616886918`; supergroup ids start with `-100`).
6. Email goes through whatever mail driver `.env` has; check it is not `log`.

## Telegram facts (from long debugging)

- The app supports two destinations only: `TELEGRAM_DAILY_PLAN_CHAT_ID` and optional `TELEGRAM_REPORT_CHAT_ID` (falls back to the Daily Plan id). One send goes to one group. Env names are case-sensitive; `php artisan serve` keeps old values until restarted.
- Upgrading a basic group to a supergroup changes its id. `php artisan telegram:check` lists chats from recent updates (never print the token).

## Known issues and open questions

- Not browser-tested: bell and badge in all four themes, Profile Telegram card, member view of the task table (rows editable, actions column), Daily Plan as a member (own rows only, locked People dropdown), import by a member. The task-drawer assignee/date locks from an earlier step no longer trigger, since members now have full task rights (harmless leftovers in `openTaskEdit` and the create-task hook).
- The sync indicator in the header may flicker when notifications are marked read or Telegram linking polls (every 5s while connecting).
- Members see the issue Delete button; deletion is now allowed for anyone who can see the task.
- Unanswered user questions: add a "Support ends" (`maint_end`) field to the product forms or remove the card (it is display-only now); where product defaults "Axis Core Suite" / "(Axis Client)" in `ModuleController::store` (lines ~56-58) should come from; send to more than one Telegram group; commit the work.
- Audit leftovers (Low, untouched): unused JS functions (`openModuleDetails`, `fetchDailyPlanReportText`, `scrollDashboardCards`, `renderDashboardTeam`, `peopleOnProjects`, `persistNewTask`, `toggleTaskIssueDrawer`, `toggleMemberLoginStatus`, `openTeamMemberPasswordReset`, `setDashboard*`), unused CSS (`.axis-overall__label`, `__hint`, `__value--warn`), `User::isDeveloper`, `teams.update` and `work-queues.update` have no UI or tests. Excel time cells import wrongly in the Actual Time column (decimal-hours handling would change).

## Check in a browser first

1. As a non-leader (no role): add/edit/import/delete a task and main task; add a Daily Plan plan and task, save, send; confirm a colleague's row has no Edit/Delete; edit your own report but not another person's.
2. As a leader: assign a task to a member, then check the member's bell, Telegram (after linking) and email.
3. Bell and badge in dark, light, mint and midnight themes.
4. Earlier unchecked items: Daily Plan Preview on an unsaved plan; finishing the last task of a main task; Add issue's Main task dropdown narrowing the Task list; Midnight theme Team/Reports pages.

## Next steps

1. Walk through "Check in a browser first" and fix what shows up.
2. Commit the uncommitted work (ask the user; do not commit unprompted).
3. Live server setup above; confirm the queue worker and cron are running.
4. Get the user's answers to the open questions above.

## Project rules to keep following (CLAUDE.md)

- Change only what is asked; keep existing behaviour, routes, filters and permissions. No documentation files unless asked.
- Add or update tests for logic changes; never claim something was tested if it was not. Use `php artisan make:` commands. Do not change dependencies without approval.
- Reuse existing components (`x-axis.drawer`, etc.); keep the AXIS look: dark navy, cyan/blue interactive, green success, amber warning, red destructive; no gradient/glow overload.
- Never print or send `.env` secrets (bot token).

## Tooling notes

- Shell is Git Bash on Windows; there is **no Python**. Use node scripts (write to a temp file, run with `node`) or the editor tools for multi-line edits.
- For UI checks without a browser: a temporary Pest test that dumps page HTML, plus `puppeteer-core` driving Chrome at `C:/Program Files/Google/Chrome/Application/chrome.exe`. Delete the temporary test afterwards.
