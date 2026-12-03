# Admin dashboard

The admin dashboard lists registered Supabase Auth accounts, including accounts created before this feature was added. It displays each account's name, email, role, confirmation status, and registration date. Task ownership and authorization continue to use the existing task policies.

## Set up an administrator

1. In the existing TaskFlow Supabase project, open **SQL Editor** and run [001_admin_dashboard.sql](../database/migrations/001_admin_dashboard.sql). For a new project, run [schema.sql](../database/schema.sql) first.
   Then run [002_task_search.sql](../database/migrations/002_task_search.sql) to add the **Task search** switch.
2. Under **Authentication → Users**, copy the UID of the existing account that should administer TaskFlow.
3. In **SQL Editor**, replace the placeholder below with that account's UID and run the statement.

~~~sql
insert into taskflow_private.admins (user_id)
values ('PASTE-ADMIN-USER-UID-HERE'::uuid)
on conflict (user_id) do nothing;
~~~

4. Sign in as that account and open **Admin dashboard** from the task dashboard. Adjust the checkboxes and select **Save changes**. The new settings apply to everyone on their next dashboard load, including administrators viewing the user dashboard.

## Verify access and visibility

1. With all switches enabled, create a test task, reload the page, edit the task, change its status, and delete it. Check the task list and statistics after each change.
2. Save a change in **Dashboard visibility**, then reload the user dashboard in another signed-in session. Confirm the selected element is hidden. Save the inverse setting and verify that the element is visible again.
3. Sign in with a second, regular account. Confirm its dashboard has no admin link and opening `/admin.php` directly returns HTTP 403. Verify that a task created by the administrator's account is absent from the regular account's task list.
4. As administrator, verify both accounts appear in the account list. Try saving settings with a missing CSRF token and confirm the request is rejected.

Visibility applies to the dashboard display. Users retain their existing permissions to manage their own tasks. The **Quick status selector** switch hides the dashboard control and leaves the current status visible as text. An administrator can change the display even when the task list is hidden.

Database membership is managed in Supabase SQL Editor. To remove an administrator's access, delete their UID from `taskflow_private.admins`. The account and its tasks remain available to the user.

## Test task search

1. With **Task list** and **Task search** enabled, search for part of a task title or a word in a visible description. Check that only matching tasks appear and the dashboard totals stay the same.
2. Search for a missing term, then click **Clear**. Verify the empty result message and the restored list.
3. Turn off **Task search** and refresh the user dashboard. Verify that the search is hidden and a previously bookmarked search shows the full task list.
