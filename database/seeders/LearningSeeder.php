<?php

namespace Database\Seeders;

use App\Models\KnowledgeArticle;
use App\Models\KnowledgeCategory;
use App\Models\Tutorial;
use App\Models\TutorialProgress;
use App\Models\User;
use App\Support\LearningSettings;
use Illuminate\Database\Seeder;

class LearningSeeder extends Seeder
{
    /**
     * Seed the knowledge base, guided tutorials and learning settings.
     */
    public function run(): void
    {
        LearningSettings::update(true, true, true);

        $categories = $this->seedCategories();
        $articles = $this->seedArticles($categories);

        $this->seedRelatedArticles($articles);
        $tutorials = $this->seedTutorials();

        $this->seedDemoProgress($tutorials);
    }

    /**
     * Create the knowledge base categories.
     *
     * @return array<string, KnowledgeCategory>
     */
    protected function seedCategories(): array
    {
        $definitions = [
            [
                'slug' => 'getting-started',
                'name' => 'Getting started',
                'description' => 'The first things to do when you join TaskFlow.',
                'icon' => 'rocket-launch',
                'color' => 'brand',
                'position' => 0,
            ],
            [
                'slug' => 'dashboard',
                'name' => 'Dashboard',
                'description' => 'Understand your workspace at a glance.',
                'icon' => 'home',
                'color' => 'blue',
                'position' => 1,
            ],
            [
                'slug' => 'projects-and-boards',
                'name' => 'Projects and boards',
                'description' => 'Plan work, organise columns and keep projects moving.',
                'icon' => 'view-columns',
                'color' => 'mint',
                'position' => 2,
            ],
            [
                'slug' => 'tasks',
                'name' => 'Tasks',
                'description' => 'Create, assign, discuss and finish work.',
                'icon' => 'clipboard-document-check',
                'color' => 'amber',
                'position' => 3,
            ],
            [
                'slug' => 'users-and-roles',
                'name' => 'Users and roles',
                'description' => 'Add teammates and give them exactly the right access.',
                'icon' => 'users',
                'color' => 'purple',
                'position' => 4,
            ],
            [
                'slug' => 'reports',
                'name' => 'Reports',
                'description' => 'See progress, workload and deadlines across the workspace.',
                'icon' => 'chart-bar',
                'color' => 'blue',
                'position' => 5,
            ],
            [
                'slug' => 'settings',
                'name' => 'Settings',
                'description' => 'Control notifications, security and personal preferences.',
                'icon' => 'cog',
                'color' => 'zinc',
                'position' => 6,
            ],
            [
                'slug' => 'help-and-faq',
                'name' => 'FAQ and troubleshooting',
                'description' => 'Quick answers when something is not where you expect it.',
                'icon' => 'lifebuoy',
                'color' => 'red',
                'position' => 7,
            ],
        ];

        $categories = [];

        foreach ($definitions as $definition) {
            $categories[$definition['slug']] = KnowledgeCategory::updateOrCreate(
                ['slug' => $definition['slug']],
                [...$definition, 'is_active' => true],
            );
        }

        return $categories;
    }

    /**
     * Create the knowledge base articles.
     *
     * @param  array<string, KnowledgeCategory>  $categories
     * @return array<string, KnowledgeArticle>
     */
    protected function seedArticles(array $categories): array
    {
        $definitions = [
            [
                'slug' => 'welcome-to-taskflow',
                'title' => 'Welcome to TaskFlow',
                'category' => 'getting-started',
                'excerpt' => 'A short introduction to what TaskFlow does and the five places you will use most.',
                'help_key' => 'getting-started',
                'icon' => 'rocket-launch',
                'featured' => true,
                'position' => 0,
                'body' => <<<'MARKDOWN'
## What TaskFlow helps you do

TaskFlow keeps projects, boards and tasks in one place so everyone can see what is happening and what comes next. You do not need to learn everything at once. Most people only use five areas:

- **Dashboard** — your personal starting point with your tasks and deadlines.
- **My Tasks** — everything assigned to you, in one list.
- **Projects** — the bigger pieces of work, with owners and dates.
- **Boards** — the columns that show how work moves from idea to done.
- **Tasks** — the individual pieces of work people pick up and complete.

## Your first ten minutes

1. Open **Settings** and check that your name and email are correct.
2. Open **My Tasks**. If your team has already assigned work to you, it will be here.
3. Open the **Dashboard** and look at the quick actions panel.
4. Open the **Help Centre** whenever you are unsure. Every page has a Help button that takes you to the right guide.

> You only see the areas your role and permissions allow. If a menu item is missing, it is not a mistake — your administrator has simply not given you that access yet.

## Guided tours

TaskFlow can highlight parts of the screen and explain them step by step. Tours are optional. You can start one from the Help Centre, or from the welcome prompt on your dashboard. You can turn tours off at any time in **Settings → Tutorials**.

## Need more help?

Browse the other guides in this Help Centre, or ask an administrator if you think you should have access to something you cannot see.
MARKDOWN,
            ],
            [
                'slug' => 'find-your-way-around-taskflow',
                'title' => 'Find your way around TaskFlow',
                'category' => 'getting-started',
                'excerpt' => 'Learn what each item in the sidebar does and when to use it.',
                'help_key' => 'navigation',
                'icon' => 'map',
                'position' => 1,
                'body' => <<<'MARKDOWN'
## The sidebar is your map

The sidebar groups the app into three areas: **Workspace**, **Management** and **Account**. The items you see depend on your role and permissions, so your sidebar may be shorter than a colleague's.

### Workspace

- **Dashboard** — your home page. It shows your tasks, upcoming deadlines and a summary of the workspace.
- **My Tasks** — every task assigned to you, including overdue work.
- **Boards** — the workflow boards you can access.
- **Notifications** — comments, assignments, mentions and deadline reminders.

### Management

- **Businesses** — the workspaces you belong to. Administrators use this to switch between clients or departments.
- **Projects** — the projects you can see.
- **Tasks** — every task you are allowed to view.
- **Users** — people and access, for administrators and managers.
- **Reports** — progress and workload statistics.

### Account

- **Settings** — your profile, password, appearance, notifications and tutorial preferences.

## Why an item might be missing

TaskFlow hides anything you cannot use. For example, if you are a viewer on a project, you will not see a **New Task** button. This keeps the screen focused and prevents accidental changes.

If you believe you need more access, ask an administrator to review your role or permissions. You can point them to the **Roles and permissions explained** guide.

## Keyboard-friendly browsing

Every page works with a keyboard. Use **Tab** to move between controls, **Enter** to activate a button and **Escape** to close dialogs or a running tour.
MARKDOWN,
            ],
            [
                'slug' => 'set-up-your-profile',
                'title' => 'Set up your profile',
                'category' => 'getting-started',
                'excerpt' => 'Keep your name, email and photo current so teammates can recognise you.',
                'help_key' => 'profile',
                'icon' => 'user-circle',
                'position' => 2,
                'body' => <<<'MARKDOWN'
## Open your profile

1. Select **Settings** in the sidebar.
2. Choose **Profile** if it is not already open.
3. Update your name, email address or photo.
4. Select **Save**.

Your name and photo appear on tasks, comments, mentions and activity timelines, so it is worth keeping them current.

## Change your password

1. Open **Settings → Security**.
2. Enter your current password when asked.
3. Choose a new password and confirm it.
4. Select **Save**.

Use a password you do not reuse elsewhere. If your workspace requires two-factor authentication, you can set it up on the same page.

## Choose light or dark mode

1. Open **Settings → Appearance**.
2. Pick **Light**, **Dark** or **System**.
3. The change applies immediately.

## Notification preferences

Open **Settings → Notifications** to choose which events should notify you. You can keep assignment and mention alerts on while muting less important updates. See the **Update your notification preferences** guide for a walkthrough.
MARKDOWN,
            ],
            [
                'slug' => 'your-dashboard-explained',
                'title' => 'Your dashboard explained',
                'category' => 'dashboard',
                'excerpt' => 'Understand each panel on the dashboard and what to do first.',
                'help_key' => 'dashboard',
                'icon' => 'home',
                'featured' => true,
                'position' => 0,
                'body' => <<<'MARKDOWN'
## The first screen after sign-in

The dashboard answers three questions: **What needs my attention?**, **What is happening in the workspace?** and **What can I do next?**

### Your statistics

The cards at the top show your assigned work: total tasks, pending, in progress, completed and overdue. Administrators see workspace-wide statistics instead, including users, projects and every task.

Select a card or the **Review overdue** button to jump to the matching task list.

### Quick actions

The **Quick actions** panel only shows things you are allowed to do. Depending on your access you may see:

- New task
- New project
- New board
- My tasks
- Manage users
- View reports
- Learning settings
- Help Centre

If a shortcut is missing, your role does not include that action yet.

### Task pipeline

The pipeline panel summarises task statuses and overdue work. Use it to spot bottlenecks before a deadline slips.

### Recent projects and tasks

These lists show the newest work in the active business. Select any row to open the project or task.

### Welcome tour

New users may see a welcome prompt offering a short guided tour. Select **Take the tour** to start it, or **Dismiss** if you prefer to explore on your own. You can always start a tour later from the Help Centre.

## A good daily routine

1. Check overdue and due-soon tasks.
2. Open **My Tasks** and move your current work forward.
3. Scan the pipeline for anything blocked.
4. Check notifications for mentions and comments.
MARKDOWN,
            ],
            [
                'slug' => 'reading-your-task-statistics',
                'title' => 'Reading your task statistics',
                'category' => 'dashboard',
                'excerpt' => 'What pending, in progress, blocked and overdue mean, and when to worry.',
                'help_key' => 'dashboard-stats',
                'icon' => 'chart-pie',
                'position' => 1,
                'body' => <<<'MARKDOWN'
## The statuses at a glance

- **Pending** — the task has not started yet.
- **In Progress** — someone is actively working on it.
- **Blocked** — work cannot continue until something else is resolved.
- **Completed** — the work is finished.

**Overdue** is not a status. It means the due date has passed and the task is not completed.

## What the numbers tell you

A healthy pipeline has work moving from pending to in progress to completed. A growing **blocked** or **overdue** count is an early warning: something is waiting too long or a deadline was unrealistic.

On the dashboard:

- **My statistics** are personal. They count only tasks assigned to you.
- **Workspace statistics** are for administrators. They count everything in the active business.

## When to act

- Review overdue tasks every morning.
- Investigate blocked tasks that have not changed for several days.
- Reassign work if one person's in-progress count keeps growing.
- Use reports when you need a wider view across projects and people.

## A note on access

Statistics only include work you are allowed to see. If a colleague mentions a project you cannot find, ask an administrator to check your project membership.
MARKDOWN,
            ],
            [
                'slug' => 'create-your-first-project',
                'title' => 'Create your first project',
                'category' => 'projects-and-boards',
                'excerpt' => 'Set up a project with an owner, a timeline and the right people.',
                'help_key' => 'projects',
                'icon' => 'folder-plus',
                'featured' => true,
                'position' => 0,
                'body' => <<<'MARKDOWN'
## Before you start

A project is a container for related work. Give it a clear name, an owner and realistic dates. You need permission to create projects; if the **New Project** button is missing, ask an administrator.

## Create the project

1. Open **Projects** in the sidebar.
2. Select **New Project**.
3. Enter a name that people will recognise, such as "Website Redesign" rather than "New project".
4. Add a short description of the outcome.
5. Choose the **owner** — the person accountable for delivery.
6. Set a **start date** and **due date**.
7. Select **Create Project**.

## Add the people

1. Open the project.
2. Use the members area to add teammates.
3. Give each person a role:
   - **Manager** — can edit the project, manage members and change settings.
   - **Member** — can contribute work on the project's boards.
   - **Viewer** — can read everything but cannot change it.

Only give manager access to people who need to change the project itself. Most contributors only need member access.

## Add a board

Projects usually have one or more boards. A board holds the columns that represent your workflow. Open the project and create a board, or go to **Boards → New Board** and choose the project.

## Keep it tidy

- Archive projects that are finished so the list stays useful.
- Keep due dates realistic; a date that keeps moving teaches people to ignore it.
- Review members when someone changes teams.
MARKDOWN,
            ],
            [
                'slug' => 'work-with-boards-and-columns',
                'title' => 'Work with boards and columns',
                'category' => 'projects-and-boards',
                'excerpt' => 'Understand columns, drag-and-drop and how board progress is calculated.',
                'help_key' => 'boards',
                'icon' => 'view-columns',
                'position' => 1,
                'body' => <<<'MARKDOWN'
## What a board is

A board shows work as columns. Each column represents a stage, such as **To Do**, **In Progress**, **Review** and **Completed**. Tasks move from left to right as they progress.

## Open a board

1. Select **Boards** in the sidebar.
2. Choose a board from the list.
3. Use the filters to narrow by project, status or owner.

## Move a task

- **Drag and drop** a card from one column to another.
- Or open the task menu on the card and choose a new status.

The task status updates automatically to match the column. If a column is marked as completed, moving a card there marks the task complete.

## Columns and statuses

Each column maps to a task status. Your administrator can rename columns and change their order, so the board can match the way your team actually works. A column marked as completed counts its tasks as done.

## Board progress

The board header shows how many tasks are complete. Progress is based on the tasks currently on the board, not on tasks that were deleted or moved elsewhere.

## Permissions

- **Viewers** can read the board but cannot move cards.
- **Members** can move and update tasks.
- **Managers** can also edit the board, its columns and its members.

If dragging does not work, check that you have member access to the board.
MARKDOWN,
            ],
            [
                'slug' => 'manage-project-members',
                'title' => 'Manage project members',
                'category' => 'projects-and-boards',
                'excerpt' => 'Add the right people to a project and choose a sensible role for each.',
                'help_key' => 'project-members',
                'icon' => 'user-group',
                'position' => 2,
                'body' => <<<'MARKDOWN'
## Who can manage members

Project managers and administrators can add or remove project members. If you cannot see the members section, you may still be able to view the project as a member or viewer.

## Add someone to a project

1. Open the project.
2. Find the **Members** section.
3. Select **Add member**.
4. Choose the person and a role.
5. Save the change.

The person now sees the project and its boards in their sidebar, subject to their overall access.

## Choose the right role

- **Manager** — accountable for the project. Can edit details, manage members and change boards.
- **Member** — does the work. Can create and update tasks.
- **Viewer** — needs visibility only. Cannot change work.

When in doubt, start with **Viewer** or **Member** and increase access only when needed.

## Remove someone

1. Open the project members list.
2. Find the person.
3. Select **Remove**.

Removing a project member does not delete their account or their comments. Historical activity remains visible.

## A quick access check

If someone says they cannot see a project:

1. Confirm they are a member of the business that owns the project.
2. Confirm they are a member of the project.
3. Check their project role — a viewer cannot create tasks.
4. Ask them to refresh the page after you change access.
MARKDOWN,
            ],
            [
                'slug' => 'create-and-assign-a-task',
                'title' => 'Create and assign a task',
                'category' => 'tasks',
                'excerpt' => 'Turn a piece of work into a clear task with an owner, a date and a priority.',
                'help_key' => 'tasks',
                'icon' => 'clipboard-document-list',
                'featured' => true,
                'position' => 0,
                'body' => <<<'MARKDOWN'
## Create a task

1. Select **Tasks** in the sidebar, then **New Task**. You can also use **New task** in the dashboard quick actions.
2. Choose the **project** and, if relevant, the **board** and column.
3. Give the task a short, action-oriented title, such as "Draft the homepage copy".
4. Add a description with the outcome and any useful context.
5. Choose one or more **assignees**.
6. Set a **priority** and a **due date**.
7. Select **Create Task**.

## Write a task people can finish

A good task has one clear outcome. If a task contains several unrelated jobs, split it. Include links, files or acceptance notes in the description rather than relying on chat history.

## Assign more than one person

You can assign several people when work is genuinely shared. The task then appears in each person's **My Tasks** list. One person should still be named in the description as the lead.

## Change an assignment

1. Open the task.
2. Edit the assignees.
3. Save.

The new assignee is notified. The previous assignee keeps access if they are still a project member.

## Delete a task

Only managers and administrators can delete tasks. Deleting removes the task and its comments from active lists. If you only want to stop work, set the status to completed or move the task to an archive column instead.
MARKDOWN,
            ],
            [
                'slug' => 'track-progress-with-statuses',
                'title' => 'Track progress with task statuses',
                'category' => 'tasks',
                'excerpt' => 'Use pending, in progress, blocked and completed consistently across the team.',
                'help_key' => 'task-status',
                'icon' => 'arrow-path',
                'position' => 1,
                'body' => <<<'MARKDOWN'
## The four statuses

- **Pending** — ready to start but not started.
- **In Progress** — actively being worked on.
- **Blocked** — cannot continue until a dependency is resolved.
- **Completed** — finished and reviewed.

Use the same meaning across the team. A status is only useful if everyone interprets it the same way.

## Update a status

1. Open the task, or use the menu on its card.
2. Choose the new status.
3. Add a comment if the change needs context.

When you move a card to a completed column on a board, the task is marked completed automatically.

## When to use blocked

Use **Blocked** when you cannot make progress, not when you are simply busy. Add a comment explaining what you are waiting for and who can unblock you. That turns a silent delay into something the team can act on.

## Completion rules

A task is completed when the work is done and any review has happened. Completing a task records the completion date and updates dashboards and reports.

If a task was completed by mistake, reopen it and set it back to in progress. The activity timeline keeps a record of both changes.

## Keeping boards accurate

Move cards as soon as the situation changes. A board that is updated daily is a reliable planning tool; a board that is updated weekly is only a rough history.
MARKDOWN,
            ],
            [
                'slug' => 'comment-mention-and-attach',
                'title' => 'Comment, mention and attach files',
                'category' => 'tasks',
                'excerpt' => 'Keep discussion on the task and bring the right person in with a mention.',
                'help_key' => 'collaboration',
                'icon' => 'chat-bubble-left-right',
                'position' => 2,
                'body' => <<<'MARKDOWN'
## Why comment on the task

Task comments keep decisions next to the work. Someone opening the task later can see what was agreed without searching through chat or email.

## Add a comment

1. Open the task.
2. Scroll to the discussion area.
3. Type your comment.
4. Select **Send**.

Comments show the author and time. The activity timeline also records important changes such as status updates and assignments.

## Mention a teammate

Type **@** and start the person's name, then choose them from the list. Mentioned people receive a notification and a link back to the task.

Only people with access to the task can be mentioned. If someone is missing from the list, they may not be a member of the project.

## Attach a file

1. Open the task or comment composer.
2. Choose **Add attachment**.
3. Select an image or document.
4. Wait for the upload to finish, then save.

Attachments are stored privately. People need access to the task to download them. Use the preview option for images and PDFs before downloading.

## Good comment habits

- Write the decision, not just "done".
- Mention the person who needs to act.
- Put links and files in the task, not in a separate chat.
- Avoid sharing passwords or sensitive data in comments.
MARKDOWN,
            ],
            [
                'slug' => 'never-miss-a-deadline',
                'title' => 'Never miss a deadline',
                'category' => 'tasks',
                'excerpt' => 'How due dates, overdue lists and deadline reminders work together.',
                'help_key' => 'deadlines',
                'icon' => 'clock',
                'position' => 3,
                'body' => <<<'MARKDOWN'
## Set realistic dates

A due date should reflect when the work can actually be finished, including review time. If a date is uncertain, say so in the description rather than choosing a date you do not believe in.

## Where deadlines appear

- **My Tasks** shows your assigned work, including an overdue filter.
- The **dashboard** shows upcoming deadlines and an overdue count.
- **Notifications** includes deadline reminders.
- **Reports** shows overdue work across projects.

## Deadline reminders

TaskFlow can remind assignees before a due date and when a task becomes overdue. Administrators control the reminder schedule. You can adjust which notifications you receive in **Settings → Notifications**.

## If a deadline will slip

1. Comment on the task as early as possible.
2. Explain the reason and the new estimate.
3. Update the due date if it has been agreed.
4. Mention the project manager if they need to make a decision.

Late news is much easier to handle than silent lateness.

## A weekly habit

Spend five minutes each Friday reviewing next week's deadlines. Move anything that is no longer realistic and confirm priorities with the people involved.
MARKDOWN,
            ],
            [
                'slug' => 'add-and-invite-team-members',
                'title' => 'Add and invite team members',
                'category' => 'users-and-roles',
                'excerpt' => 'Create an account, choose a starting role and help a new teammate get in.',
                'help_key' => 'users',
                'icon' => 'user-plus',
                'audiences' => ['permissions' => ['manage-users']],
                'position' => 0,
                'body' => <<<'MARKDOWN'
## Who can add people

Administrators and anyone with the **Manage users** permission can create accounts. If you cannot see **Users** in the sidebar, you do not have this access.

## Create an account

1. Open **Users** in the sidebar.
2. Select **New User**.
3. Enter the person's name and email address.
4. Choose their global role and any additional permissions.
5. Set a temporary password or send an invitation, depending on your setup.
6. Select **Create User**.

The person can sign in once their account is active. If your workspace sends invitations, they will receive an email with the next step.

## Give a sensible starting point

New teammates usually start with:

- The **User** global role.
- Membership of the relevant business.
- **Member** access to the projects they will work on.

Add administrative permissions only when the person genuinely needs them. It is easier to add access later than to undo a mistake.

## Deactivate instead of deleting

If someone leaves, set their account to inactive. This keeps their comments and activity history intact while preventing sign-in. Delete an account only when you are sure the history is not needed.

## After you add someone

1. Add them to the right business.
2. Add them to their projects and boards.
3. Tell them which guide to read first — **Welcome to TaskFlow** is a good start.
4. Ask them to check **Settings → Tutorials** if they want a guided tour.
MARKDOWN,
            ],
            [
                'slug' => 'roles-and-permissions-explained',
                'title' => 'Roles and permissions explained',
                'category' => 'users-and-roles',
                'excerpt' => 'How global roles, business roles, project roles and permissions combine.',
                'help_key' => 'roles',
                'icon' => 'shield-check',
                'position' => 1,
                'body' => <<<'MARKDOWN'
## Access is layered

TaskFlow combines several kinds of access:

- **Global role** — administrator or user. Administrators can manage the whole workspace.
- **Business role** — business administrator, project manager, member or viewer within a business.
- **Project and board role** — manager, member or viewer on a specific project or board.
- **Permissions** — extra abilities such as managing users, viewing reports or creating tasks.

Your effective access is the **highest** level you have from any of these sources. A project manager on one project does not automatically become a manager everywhere.

## What the roles mean

### Global administrator

Can manage users, businesses, learning content and reports. Sees every business unless they switch into a specific one.

### Business administrator

Runs a business workspace. Can manage its projects, members and settings.

### Project manager

Can create and manage projects and boards, and manage the work inside them.

### Member

Can create and update tasks on projects they belong to. Cannot change project settings or manage members.

### Viewer

Can read projects, boards and tasks but cannot change anything.

## Permissions

Permissions add specific abilities without changing someone's role. For example, a member can be given **View reports** without becoming an administrator. Only give a permission when the person needs that exact action.

## Why the interface changes

TaskFlow hides buttons, menu items and pages you cannot use. It also checks every action on the server, so a hidden button cannot be bypassed with a direct link.

## Review access regularly

When someone changes team or takes on a new responsibility, review their business and project roles. Remove access that is no longer needed. The **Change someone's access** guide explains how.
MARKDOWN,
            ],
            [
                'slug' => 'change-someones-access',
                'title' => "Change someone's access",
                'category' => 'users-and-roles',
                'excerpt' => 'Update a role or permission and make sure the change takes effect.',
                'help_key' => 'change-access',
                'icon' => 'key',
                'audiences' => ['permissions' => ['manage-users']],
                'position' => 2,
                'body' => <<<'MARKDOWN'
## Open the person's account

1. Go to **Users**.
2. Find the person and select **Edit**.
3. Review their global role, permissions and active status.

## Change a global role or permission

1. Adjust the role or tick the permissions they need.
2. Select **Save changes**.
3. Ask the person to refresh the page.

Permission changes apply immediately. Hidden menu items and buttons appear or disappear on the next page load.

## Change project access

1. Open the project.
2. Find the members list.
3. Change the person's project role, or remove them from the project.

Project roles affect that project only. Removing someone from a project does not remove their business membership.

## Change business access

1. Open **Businesses** and choose the business.
2. Find the member and update their business role.
3. Save.

Business roles apply across the projects in that business, unless a project gives more specific access.

## A safe change checklist

- Give the smallest access that lets the person do their job.
- Prefer project membership over a global permission.
- Remove access when a project ends.
- Tell the person what changed so they are not surprised by a missing button.
MARKDOWN,
            ],
            [
                'slug' => 'switch-between-businesses',
                'title' => 'Switch between businesses',
                'category' => 'getting-started',
                'excerpt' => 'Move between client or department workspaces without signing out.',
                'help_key' => 'businesses',
                'icon' => 'building-office-2',
                'position' => 3,
                'body' => <<<'MARKDOWN'
## What a business is

A business is a workspace. It groups projects, boards, tasks and people. If you work with more than one client or department, you may belong to several businesses.

## Switch business

1. Use the business switcher in the top bar.
2. Choose the business you want.
3. The dashboard, projects, boards and tasks now show that business only.

Your choice is remembered for your session. Signing out and back in returns you to your default business.

## Administrators without a business

Global administrators can view the whole workspace when no business is selected. Selecting a business narrows the view to that business.

## Why you might not see a business

You only see businesses you are a member of. If a business is missing, ask its administrator to add you.

## Keep work in the right place

Before creating a project or task, check the business switcher. Work created in the wrong business is visible to the wrong group of people.
MARKDOWN,
            ],
            [
                'slug' => 'read-your-reports',
                'title' => 'Read your reports',
                'category' => 'reports',
                'excerpt' => 'Understand project progress, workload and overdue reporting.',
                'help_key' => 'reports',
                'icon' => 'chart-bar',
                'audiences' => ['permissions' => ['view-reports']],
                'position' => 0,
                'body' => <<<'MARKDOWN'
## Who can open reports

Reports are available to administrators and anyone with the **View reports** permission. If **Reports** is missing from your sidebar, ask an administrator.

## What reports show

- **Project progress** — completed work compared with the total.
- **Task status breakdown** — pending, in progress, blocked and completed.
- **Overdue work** — tasks past their due date.
- **Workload** — how work is distributed across people.
- **Tutorial completion** — how many people have finished guided tours.

## Use reports for decisions

A report is useful when it changes what you do next. Look for patterns rather than single numbers:

- A project with many blocked tasks may need a dependency removed.
- One person with a very high workload may need work reassigned.
- A team with low tutorial completion may need a shorter onboarding path.

## Filters and the active business

Reports respect the active business. Switch business first if you want to compare workspaces, then open reports again.

## Exporting and sharing

Use the print or export options if your workspace provides them. Otherwise, take a screenshot of the panel you need and share it with the people who can act on it.

## A monthly review

Set aside time each month to review progress, overdue work and workload. Small corrections now prevent larger problems later.
MARKDOWN,
            ],
            [
                'slug' => 'update-notification-preferences',
                'title' => 'Update your notification preferences',
                'category' => 'settings',
                'excerpt' => 'Choose which comments, assignments and reminders reach you.',
                'help_key' => 'notifications',
                'icon' => 'bell',
                'position' => 0,
                'body' => <<<'MARKDOWN'
## Open notification settings

1. Select **Settings** in the sidebar.
2. Choose **Notifications**.

## What you can control

TaskFlow groups notifications by category, such as:

- Assignments
- Comments and mentions
- Deadline reminders
- Status changes
- Workspace updates

Turn a category off when it creates noise. Keep assignments and mentions on if you need to respond quickly.

## The notification centre

The bell icon in the sidebar shows unread notifications. Open it to see the full list. Select a notification to jump to the task or project it refers to.

Use **Mark all as read** when you have reviewed everything.

## Mentions are direct

If someone mentions you with **@**, you receive a notification even if general comment alerts are off. Mentions are treated as a direct request.

## Email and in-app

Your workspace may send some notifications by email as well as in the app. The preference page shows which channels are available. If an email is missing, check your spam folder and confirm your address in **Settings → Profile**.

## If notifications are too quiet

- Confirm the relevant category is enabled.
- Check that you are assigned to the task or mentioned in the comment.
- Ask an administrator whether the workspace has notifications configured.
MARKDOWN,
            ],
            [
                'slug' => 'keep-your-account-secure',
                'title' => 'Keep your account secure',
                'category' => 'settings',
                'excerpt' => 'Password, two-factor authentication and safe sign-in habits.',
                'help_key' => 'security',
                'icon' => 'lock-closed',
                'position' => 1,
                'body' => <<<'MARKDOWN'
## Use a strong password

Choose a password that is long, unique and not used on another site. A password manager makes this much easier. Never share your password with a colleague.

## Change your password

1. Open **Settings → Security**.
2. Confirm your current password if asked.
3. Enter and confirm the new password.
4. Save.

## Two-factor authentication

If your workspace supports it, set up two-factor authentication on the same page. You will need your authenticator app when signing in. Store recovery codes somewhere safe and offline.

## Sign-in habits

- Lock your screen when you step away.
- Sign out on shared computers.
- Check the browser address before entering your password.
- Report suspicious emails that ask you to sign in.

## If you think your account was used

1. Change your password immediately.
2. Turn on two-factor authentication if it is not already on.
3. Tell an administrator.
4. Review recent activity in your projects and notifications.

## Administrators

Administrators should review inactive accounts regularly, remove access that is no longer needed and keep at least two people able to manage users in case of absence.
MARKDOWN,
            ],
            [
                'slug' => 'frequently-asked-questions',
                'title' => 'Frequently asked questions',
                'category' => 'help-and-faq',
                'excerpt' => 'Quick answers to the questions new users ask most often.',
                'help_key' => 'faq',
                'icon' => 'question-mark-circle',
                'featured' => true,
                'position' => 0,
                'body' => <<<'MARKDOWN'
## Why can I not see a project?

You are probably not a member of it. Ask a project manager to add you, or ask an administrator to check your business membership.

## Why is the New Task button missing?

You need permission to create tasks on that project. A viewer cannot create work. Ask for member access if you need it.

## Can I undo a status change?

Yes. Open the task and set the status back. The activity timeline keeps a record of both changes.

## Why did a task disappear from my list?

It may have been completed, reassigned or moved to another project. Check **My Tasks**, then ask the project manager if you still cannot find it.

## Can I delete a project?

Only managers and administrators can delete projects. Consider archiving instead so history is preserved.

## Why do I see different menus from a colleague?

TaskFlow hides what you cannot use. Your role and permissions determine which areas and actions are available.

## How do I stop guided tours?

Open **Settings → Tutorials** and turn guided tutorials off. The written guides remain available.

## How do I restart a tour?

Open the Help Centre, find the tour and select **Restart tour**. You can also reset your progress in **Settings → Tutorials**.

## Who can see my comments?

People with access to the task or project. Mentions notify the person directly, but they still need access to open the task.

## How do I get more access?

Ask an administrator. Point them to the guide **Roles and permissions explained** so you both use the same terms.
MARKDOWN,
            ],
            [
                'slug' => 'troubleshooting-common-problems',
                'title' => 'Troubleshooting common problems',
                'category' => 'help-and-faq',
                'excerpt' => 'What to try when a page, button or notification does not behave as expected.',
                'help_key' => 'troubleshooting',
                'icon' => 'wrench-screwdriver',
                'position' => 1,
                'body' => <<<'MARKDOWN'
## A page will not load

1. Refresh the page.
2. Check that you are still signed in.
3. Try the same page in a new tab.
4. If it still fails, note the time and tell an administrator.

## A button is missing

Most missing buttons are a permission decision, not a bug. Compare what you see with a colleague who has more access. If you need the action, request the specific role or permission.

## A change did not save

- Check for a validation message near the field.
- Make sure required fields are filled.
- Refresh and try again.
- If the form contains a long description, copy it somewhere safe before retrying.

## Drag and drop is not working

Drag and drop needs a mouse or touch gesture. On a keyboard, open the task menu and change the status there. If dragging still fails, confirm you have member access to the board.

## Notifications are missing

1. Check **Settings → Notifications**.
2. Confirm you are assigned to the task or mentioned in the comment.
3. Open the notification centre and select **Mark all as read** only after reviewing.
4. Ask an administrator whether the workspace has a queue worker running if emails are delayed.

## A tour will not start

Guided tours may be turned off for the workspace or for your account. Check **Settings → Tutorials**. Written guides work independently of tours.

## Something looks out of date

TaskFlow updates in real time for your own actions. If a colleague's change is not visible, refresh the page. If the problem continues, report it with the page name, what you expected and what you saw.

## When to ask for help

Ask an administrator when you need access, when data looks wrong, or when an error prevents you from working. Include the page, the time and a screenshot if possible.
MARKDOWN,
            ],
            [
                'slug' => 'manage-help-and-tutorials',
                'title' => 'Manage the Help Centre and tutorials',
                'category' => 'help-and-faq',
                'excerpt' => 'Publish guides, organise categories and keep onboarding tours relevant.',
                'help_key' => 'learning-admin',
                'icon' => 'academic-cap',
                'audiences' => ['permissions' => ['manage-learning']],
                'position' => 2,
                'body' => <<<'MARKDOWN'
## Who can manage learning content

Administrators and anyone with the **Manage learning content** permission see a **Learning** group in the sidebar.

## Write an article

1. Open **Learning → Articles**.
2. Select **New article**.
3. Give it a clear title and a one-sentence summary.
4. Write the body in plain language. Use short headings and numbered steps.
5. Choose a category and, optionally, a contextual help key.
6. Select **Published** when it is ready.
7. Save.

Use **Preview** to check the rendered guide before publishing. Drafts are only visible to learning managers.

## Organise categories

Open **Learning → Categories** to add or edit topics. Keep names short and familiar. A category with no published articles still appears in the Help Centre, so hide or remove empty categories.

## Build a tutorial

1. Open **Learning → Tutorials**.
2. Select **New tutorial**.
3. Add a title, description and audience.
4. Add steps. Each step can target a page and highlight an element with a CSS selector.
5. Choose whether the tour should introduce itself on a first dashboard visit.
6. Save, then use **Preview** to walk through it as a learner would.

## Target the right people

Audiences can match global roles, business roles, project roles and permissions. Leave every option empty to offer content to everyone. Use step-level audiences when only some people should see a particular step.

## Keep content healthy

- Review completion statistics on the tutorials page.
- Reset progress when a tour changes significantly.
- Check the list of learners with unfinished tours.
- Turn off tours that are no longer accurate instead of leaving misleading steps live.
MARKDOWN,
            ],
        ];

        $articles = [];
        $author = User::query()->where('email', 'admin@taskflow.test')->first();

        foreach ($definitions as $definition) {
            $category = $categories[$definition['category']];

            $article = KnowledgeArticle::updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'knowledge_category_id' => $category->id,
                    'created_by' => $author?->id,
                    'updated_by' => $author?->id,
                    'title' => $definition['title'],
                    'excerpt' => $definition['excerpt'],
                    'body' => $definition['body'],
                    'help_key' => $definition['help_key'],
                    'icon' => $definition['icon'],
                    'audiences' => $definition['audiences'] ?? null,
                    'is_published' => true,
                    'is_featured' => $definition['featured'] ?? false,
                    'position' => $definition['position'],
                ],
            );

            $articles[$definition['slug']] = $article;
        }

        return $articles;
    }

    /**
     * Link the guides readers are most likely to open next.
     *
     * @param  array<string, KnowledgeArticle>  $articles
     */
    protected function seedRelatedArticles(array $articles): void
    {
        $relations = [
            'welcome-to-taskflow' => ['your-dashboard-explained', 'find-your-way-around-taskflow', 'create-and-assign-a-task'],
            'find-your-way-around-taskflow' => ['welcome-to-taskflow', 'roles-and-permissions-explained', 'frequently-asked-questions'],
            'set-up-your-profile' => ['update-notification-preferences', 'keep-your-account-secure', 'welcome-to-taskflow'],
            'your-dashboard-explained' => ['reading-your-task-statistics', 'create-and-assign-a-task', 'never-miss-a-deadline'],
            'reading-your-task-statistics' => ['your-dashboard-explained', 'read-your-reports', 'track-progress-with-statuses'],
            'create-your-first-project' => ['work-with-boards-and-columns', 'manage-project-members', 'create-and-assign-a-task'],
            'work-with-boards-and-columns' => ['create-your-first-project', 'track-progress-with-statuses', 'manage-project-members'],
            'manage-project-members' => ['roles-and-permissions-explained', 'create-your-first-project', 'change-someones-access'],
            'create-and-assign-a-task' => ['track-progress-with-statuses', 'never-miss-a-deadline', 'comment-mention-and-attach'],
            'track-progress-with-statuses' => ['create-and-assign-a-task', 'reading-your-task-statistics', 'never-miss-a-deadline'],
            'comment-mention-and-attach' => ['create-and-assign-a-task', 'update-notification-preferences', 'never-miss-a-deadline'],
            'never-miss-a-deadline' => ['create-and-assign-a-task', 'reading-your-task-statistics', 'update-notification-preferences'],
            'add-and-invite-team-members' => ['roles-and-permissions-explained', 'change-someones-access', 'manage-project-members'],
            'roles-and-permissions-explained' => ['change-someones-access', 'add-and-invite-team-members', 'manage-project-members'],
            'change-someones-access' => ['roles-and-permissions-explained', 'add-and-invite-team-members', 'manage-project-members'],
            'switch-between-businesses' => ['create-your-first-project', 'your-dashboard-explained', 'frequently-asked-questions'],
            'read-your-reports' => ['reading-your-task-statistics', 'track-progress-with-statuses', 'manage-help-and-tutorials'],
            'update-notification-preferences' => ['comment-mention-and-attach', 'never-miss-a-deadline', 'keep-your-account-secure'],
            'keep-your-account-secure' => ['set-up-your-profile', 'update-notification-preferences', 'troubleshooting-common-problems'],
            'frequently-asked-questions' => ['troubleshooting-common-problems', 'roles-and-permissions-explained', 'welcome-to-taskflow'],
            'troubleshooting-common-problems' => ['frequently-asked-questions', 'update-notification-preferences', 'keep-your-account-secure'],
            'manage-help-and-tutorials' => ['roles-and-permissions-explained', 'read-your-reports', 'frequently-asked-questions'],
        ];

        foreach ($relations as $slug => $relatedSlugs) {
            $article = $articles[$slug] ?? null;

            if ($article === null) {
                continue;
            }

            $article->syncRelatedArticles(
                collect($relatedSlugs)
                    ->map(fn (string $relatedSlug) => $articles[$relatedSlug] ?? null)
                    ->filter()
                    ->map(fn (KnowledgeArticle $related) => $related->id)
                    ->all(),
            );
        }
    }

    /**
     * Create the guided tutorials and their steps.
     *
     * @return array<string, Tutorial>
     */
    protected function seedTutorials(): array
    {
        $definitions = [
            [
                'slug' => 'find-your-way-around',
                'title' => 'Find your way around TaskFlow',
                'description' => 'A two-minute tour of your dashboard, quick actions and the Help Centre.',
                'icon' => 'sparkles',
                'audiences' => null,
                'auto_introduce' => true,
                'position' => 0,
                'estimated_minutes' => 2,
                'steps' => [
                    [
                        'title' => 'This is your dashboard',
                        'body' => 'The dashboard is your starting point. It shows your tasks, upcoming deadlines and the latest activity in the workspace. The sidebar is always available on the left.',
                        'target_selector' => '[data-tutorial=nav-dashboard]',
                        'route_pattern' => 'dashboard',
                        'placement' => 'right',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Start work in one click',
                        'body' => 'Quick actions only show the things you are allowed to do. Create a task or project, open your task list, or jump to management pages from here.',
                        'target_selector' => '#quick-actions',
                        'route_pattern' => 'dashboard',
                        'placement' => 'bottom',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'See the whole pipeline',
                        'body' => 'The task pipeline shows how work is distributed across statuses and highlights anything overdue. Use it to spot bottlenecks before a deadline slips.',
                        'target_selector' => '#task-pipeline',
                        'route_pattern' => 'dashboard',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Help is built in',
                        'body' => 'Every page has a Help button, and the Help Centre holds searchable guides and tours. You can reopen this tour from there whenever you need a refresher.',
                        'target_selector' => '[data-tutorial=nav-help]',
                        'route_pattern' => 'dashboard',
                        'placement' => 'right',
                        'audiences' => null,
                    ],
                ],
            ],
            [
                'slug' => 'create-and-assign-a-task',
                'title' => 'Create and assign a task',
                'description' => 'Learn how to turn a piece of work into a clear, assigned task.',
                'icon' => 'clipboard-document-list',
                'audiences' => ['permissions' => ['create-tasks', 'manage-tasks']],
                'auto_introduce' => false,
                'position' => 1,
                'estimated_minutes' => 3,
                'steps' => [
                    [
                        'title' => 'Filter to the work you need',
                        'body' => 'The task page brings every task you can see into one place. Use the search box, project filter and overdue switch to narrow the list.',
                        'target_selector' => '[data-tutorial=tasks-filters]',
                        'route_pattern' => 'tasks.index',
                        'placement' => 'bottom',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Move work between columns',
                        'body' => 'Each column is a stage. Drag a card to the next column, or use the card menu, and the task status updates automatically.',
                        'target_selector' => '[data-tutorial=task-board]',
                        'route_pattern' => 'tasks.index',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Create the task',
                        'body' => 'Give the task one clear outcome, choose the project and board, assign the people doing the work, then set a priority and a realistic due date.',
                        'target_selector' => '[data-tutorial=task-form]',
                        'route_pattern' => 'tasks.create',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Your own work lives here',
                        'body' => 'My Tasks collects everything assigned to you, including overdue work. Check it at the start of each day to decide what to move forward.',
                        'target_selector' => '[data-tutorial=nav-my-tasks]',
                        'route_pattern' => 'tasks.index',
                        'placement' => 'right',
                        'audiences' => null,
                    ],
                ],
            ],
            [
                'slug' => 'manage-your-team',
                'title' => 'Manage your team',
                'description' => 'Add people, review access and keep the user list healthy.',
                'icon' => 'users',
                'audiences' => ['permissions' => ['manage-users']],
                'auto_introduce' => false,
                'position' => 2,
                'estimated_minutes' => 3,
                'steps' => [
                    [
                        'title' => 'Everyone in one place',
                        'body' => 'The user list shows every account you can manage, with their role and status. Search by name or email to find someone quickly.',
                        'target_selector' => '[data-tutorial=users-table]',
                        'route_pattern' => 'users.index',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Add a teammate',
                        'body' => 'Create the account with a name and email, then choose a starting role. Give the smallest access that lets the person do their job.',
                        'target_selector' => '[data-tutorial=user-form]',
                        'route_pattern' => 'users.create',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Review permissions',
                        'body' => 'Permissions add specific abilities without changing a role. Use them for things like viewing reports or managing learning content.',
                        'target_selector' => '[data-tutorial=user-form]',
                        'route_pattern' => 'users.create',
                        'placement' => 'bottom',
                        'audiences' => null,
                    ],
                ],
            ],
            [
                'slug' => 'set-up-a-project-and-board',
                'title' => 'Set up a project and board',
                'description' => 'Create the container for work, then give it a workflow.',
                'icon' => 'view-columns',
                'audiences' => ['permissions' => ['create-projects', 'create-boards']],
                'auto_introduce' => false,
                'position' => 3,
                'estimated_minutes' => 4,
                'steps' => [
                    [
                        'title' => 'Start with the project list',
                        'body' => 'Projects group related work. Use the filters to check whether a project already exists before creating a duplicate.',
                        'target_selector' => '[data-tutorial=projects-list]',
                        'route_pattern' => 'projects.index',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Create the project',
                        'body' => 'Give the project a clear name, an accountable owner and realistic dates. The description should explain the outcome, not just the activity.',
                        'target_selector' => '[data-tutorial=project-form]',
                        'route_pattern' => 'projects.create',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Add a workflow board',
                        'body' => 'Boards hold the columns that show how work moves. Most teams start with To Do, In Progress, Review and Completed.',
                        'target_selector' => '[data-tutorial=boards-list]',
                        'route_pattern' => 'boards.index',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Name the board and choose the project',
                        'body' => 'A board belongs to a project. Give it a name people will recognise and set a due date if the board represents a sprint or delivery window.',
                        'target_selector' => '[data-tutorial=board-form]',
                        'route_pattern' => 'boards.create',
                        'placement' => 'top',
                        'audiences' => null,
                    ],
                ],
            ],
            [
                'slug' => 'a-quick-tour-for-managers',
                'title' => 'A quick tour for managers',
                'description' => 'The shortcuts managers use most, including reports and team access.',
                'icon' => 'briefcase',
                'audiences' => [
                    'business_roles' => ['business_admin', 'project_manager'],
                    'project_roles' => ['manager'],
                    'permissions' => ['manage-projects', 'manage-boards'],
                ],
                'auto_introduce' => false,
                'position' => 4,
                'estimated_minutes' => 2,
                'steps' => [
                    [
                        'title' => 'Your management shortcuts',
                        'body' => 'Managers see extra quick actions for projects, boards, reports and people. The exact list depends on the permissions your administrator has given you.',
                        'target_selector' => '#quick-actions',
                        'route_pattern' => 'dashboard',
                        'placement' => 'bottom',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Keep an eye on projects',
                        'body' => 'The projects list shows owners, dates and status. Use it to spot work that is planning too long or has no clear owner.',
                        'target_selector' => '[data-tutorial=nav-projects]',
                        'route_pattern' => 'dashboard',
                        'placement' => 'right',
                        'audiences' => null,
                    ],
                    [
                        'title' => 'Reports help you decide',
                        'body' => 'Reports show progress, workload and overdue work. Open them before a planning meeting so decisions are based on the current picture.',
                        'target_selector' => '[data-tutorial=nav-reports]',
                        'route_pattern' => 'dashboard',
                        'placement' => 'right',
                        'audiences' => ['permissions' => ['view-reports']],
                    ],
                    [
                        'title' => 'Manage people and access',
                        'body' => 'If you can manage users, the Users page lets you add teammates and adjust their roles. Give the smallest access that lets them do their job.',
                        'target_selector' => '[data-tutorial=nav-users]',
                        'route_pattern' => 'dashboard',
                        'placement' => 'right',
                        'audiences' => ['permissions' => ['manage-users']],
                    ],
                ],
            ],
        ];

        $tutorials = [];

        foreach ($definitions as $definition) {
            $tutorial = Tutorial::updateOrCreate(
                ['slug' => $definition['slug']],
                [
                    'title' => $definition['title'],
                    'description' => $definition['description'],
                    'icon' => $definition['icon'],
                    'audiences' => $definition['audiences'],
                    'is_active' => true,
                    'auto_introduce' => $definition['auto_introduce'],
                    'position' => $definition['position'],
                    'estimated_minutes' => $definition['estimated_minutes'],
                ],
            );

            foreach ($definition['steps'] as $index => $step) {
                $tutorial->steps()->updateOrCreate(
                    ['position' => $index],
                    [
                        'title' => $step['title'],
                        'body' => $step['body'],
                        'target_selector' => $step['target_selector'],
                        'route_pattern' => $step['route_pattern'],
                        'placement' => $step['placement'],
                        'audiences' => $step['audiences'],
                    ],
                );
            }

            $tutorial->steps()->where('position', '>=', count($definition['steps']))->delete();

            $tutorials[$definition['slug']] = $tutorial;
        }

        return $tutorials;
    }

    /**
     * Give the demo accounts a little history to display.
     *
     * @param  array<string, Tutorial>  $tutorials
     */
    protected function seedDemoProgress(array $tutorials): void
    {
        $admin = User::query()->where('email', 'admin@taskflow.test')->first();
        $manager = User::query()->where('email', 'priya@taskflow.test')->first();

        $dashboardTour = $tutorials['find-your-way-around'] ?? null;

        if ($dashboardTour === null) {
            return;
        }

        if ($admin !== null) {
            TutorialProgress::updateOrCreate(
                ['user_id' => $admin->id, 'tutorial_id' => $dashboardTour->id],
                [
                    'current_step' => 4,
                    'started_at' => now()->subDays(6),
                    'completed_at' => now()->subDays(6)->addMinutes(3),
                    'dismissed_at' => null,
                    'last_seen_at' => now()->subDays(6)->addMinutes(3),
                ],
            );
        }

        if ($manager !== null) {
            TutorialProgress::updateOrCreate(
                ['user_id' => $manager->id, 'tutorial_id' => $dashboardTour->id],
                [
                    'current_step' => 1,
                    'started_at' => now()->subDay(),
                    'completed_at' => null,
                    'dismissed_at' => null,
                    'last_seen_at' => now()->subHours(4),
                ],
            );
        }
    }
}
