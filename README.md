# TaskFlow

TaskFlow is a responsive web application for organizing daily tasks, setting due dates, and tracking progress. It was developed as a university project for **Web Development** and **Software Testing**, with a PHP application and a separate Java browser test suite.

![TaskFlow dashboard showing sample tasks and status counts](docs/screenshots/03-dashboard-sample.png)

## User dashboard

- Register with an email address, confirm it, and sign in with Supabase Auth.
- Create, view, edit, and delete your own tasks. Each task can have a description and a due date.
- Move tasks between **Pending**, **In Progress**, and **Completed**.
- Search by title or visible description. Search ignores letter case and filters the task list while the dashboard totals continue to reflect all your tasks.
- Use the task dashboard on desktop or mobile.

## Admin dashboard

Administrators can review registered accounts, including accounts created before the admin feature was added. The list shows each account's name, email, role, email confirmation status, and registration date.

The admin can show or hide the statistics cards, task list, search, task descriptions, dates, quick status selector, and task action buttons. Changes apply to all users on their next dashboard load. These switches control visibility. Supabase Row Level Security continues to enforce task ownership. [Administrator setup and verification](docs/admin.md)

## Technology stack

| Layer | Technology |
| --- | --- |
| Frontend | HTML5, CSS3, JavaScript |
| Backend | PHP 8.1+ and cURL |
| Authentication and data | Supabase Auth, PostgreSQL, PostgREST |
| Testing | Manual test cases, Selenium WebDriver, Java 17+, JUnit 5, Maven |

## Architecture and security

PHP renders the pages, validates form submissions, and sends requests to Supabase. Authentication tokens are stored in the server-side PHP session. Forms use CSRF tokens, and user-provided content is escaped before rendering.

Each row in `public.tasks` has a UUID primary key and a `user_id` linked to `auth.users`. A task also stores its title, description, status, optional due date, and creation timestamp. PostgreSQL uses the authenticated user's ID to assign ownership. Row Level Security policies enforce ownership for reads, inserts, updates, and deletes.

## Run locally

### 1. Install the prerequisites

Use PHP 8.1 or later with the cURL extension enabled. On Windows, XAMPP provides PHP. The commands below use PHP's built-in development server, so XAMPP's Apache and MySQL services can stay stopped.

### 2. Set up Supabase

1. For a **new** Supabase project, enable the Data API and run [database/schema.sql](database/schema.sql) once in **SQL Editor**. If you already use TaskFlow, keep using the same project and skip this step.
2. Apply any pending migrations in order. Run [001_admin_dashboard.sql](database/migrations/001_admin_dashboard.sql) to enable the admin dashboard, then [002_task_search.sql](database/migrations/002_task_search.sql) to enable search and its visibility control.
3. For admin access, copy your account UID from **Authentication → Users** and follow the [administrator setup instructions](docs/admin.md). Then sign in as that account to see **Admin dashboard**.
4. Under **Authentication → URL Configuration**, set **Site URL** to `http://127.0.0.1:8000` and save it.
5. Copy the **Project URL** and **Publishable key** beginning with `sb_publishable_`. When email confirmation is enabled, configure Supabase SMTP for your test recipients.

### 3. Configure the application

Copy [config/local.example.php](config/local.example.php) to `config/local.override.php`. Set `url` and `key` to the values for your Supabase project. Git ignores the override file. The server also accepts the `SUPABASE_URL` and `SUPABASE_PUBLISHABLE_KEY` environment variables. Use a publishable key with the user's session token for database requests.

### 4. Start the server

From the project root, run this command if PHP is on your PATH:

~~~sh
php -S 127.0.0.1:8000 -t public
~~~

On Windows with XAMPP installed in `C:\xampp`, run this in PowerShell:

~~~powershell
& 'C:\xampp\php\php.exe' -S 127.0.0.1:8000 -t public
~~~

Keep the terminal open, then open [TaskFlow at localhost](http://127.0.0.1:8000/). Local use requires internet access for Supabase. If you register a new account, open the email confirmation link on the same computer while PHP is running. If you configure Apache separately, use `public/` as the document root.

## Testing

- **Manual testing** covers registration, sign-in, validation, task operations, sign-out, and account isolation. Use two separate accounts for the isolation test. [Manual test cases](docs/manual-tests.md)
- **Admin and search checks** cover account-list permissions, visibility switches, search matching, and unchanged task totals. [Admin and search checks](docs/admin.md#verify-access-and-visibility)
- **Automated testing** covers browser interactions, form validation, authentication, and the task lifecycle. The project is under [selenium/](selenium/).
- **Verification** records checks performed against the app, a local Supabase substitute, and a local PostgreSQL environment. [Verification notes](docs/verification.md)

With PHP running, install Java 17 or later, Maven, and Chrome. Run the following in PowerShell from the project root, replacing the example values with credentials for a confirmed test account:

~~~powershell
$env:TASKFLOW_TEST_EMAIL = 'test-account@example.com'
$env:TASKFLOW_TEST_PASSWORD = 'your-test-password'
mvn -f selenium/pom.xml test
~~~

On Bash, set the same variables with `export` before running Maven. Tests that require an account are skipped when the necessary credentials are missing. JUnit reports are written to `selenium/target/surefire-reports/`. Use `-Dtaskflow.headless=true` to run Chrome headlessly or `-Dtaskflow.url=URL` to test a different base URL.

## Repository structure

| Directory | Contents |
| --- | --- |
| `public/` | Web pages, form handlers, styles, and scripts |
| `views/` | Shared PHP templates |
| `config/` | Session setup and Supabase integration |
| `database/` | PostgreSQL schema, Row Level Security policies, and migrations |
| `selenium/` | Java browser tests and Maven configuration |
| `docs/` | Manual test cases, verification notes, and screenshots |

## Team members

| Name | Role or contribution | GitHub |
| --- | --- | --- |
| *Anas Essam Mohamed* | *Team Leader* | *https://github.com/anasessam-CS* |
| *Marco Magdy Nessim* | *Team Member* | *https://github.com/marco94-cyber* |
| *Abanoub Bahaa Nabil* | *Team Member* | *https://github.com/bahaabebo11108-wq* |
| *Mohamed Abdou Hussein* | *Team Member* | ** |

## Screenshots and demo

[Sign in](docs/screenshots/01-login.png) · [Registration](docs/screenshots/02-registration.png) · [Edit a task](docs/screenshots/04-edit-task-sample.png) · [Mobile dashboard](docs/screenshots/05-mobile-dashboard-sample.png) · [University demo guide](docs/demo.md)

## Shared workspaces

Create workspaces and Kanban boards, organize cards in lists, and share individual boards with confirmed TaskFlow users. Apply migrations 003–005 to enable boards, empty-list deletion, and board labels. The admin dashboard includes controls for workspace navigation and label visibility. [Workspace setup and verification](docs/workspaces.md)
