# Workspaces and shared boards

Run `database/migrations/003_workspaces.sql` in the existing TaskFlow Supabase project after migrations 001 and 002. Then run [migration 004](../database/migrations/004_delete_empty_lists.sql) to enable list deletion. Sign in and choose **Workspaces** on the personal dashboard.

1. Create a workspace, then create a board inside it. Every new board starts with **To Do**, **Doing**, and **Done**.
2. Use **Add a list** or open **List settings** to rename a list. In **List settings**, **Delete list** is available once the list is empty. Move the cards to another list first to preserve them. Add cards inside a list, open **Edit card** to update or delete one, and drag a card by its handle and drop it on another list. The **Move to** control inside **Edit card** also supports keyboard input.
3. To share a board, its owner enters the email of a confirmed TaskFlow user under **Share board**. The user will see that board in **Workspaces**. The owner can remove access from the same panel.

Members can add and rename lists and manage cards on boards shared with them. The workspace owner can create boards and manage board membership. Personal tasks are still available under **My tasks**. Board cards use separate storage and permissions.

## Verify with two accounts

1. Create a workspace and two boards as the owner. Share only the first board.
2. As the invited account, confirm the shared board appears and the other board stays inaccessible, including by direct URL.
3. Add and edit a card, move it to **Doing**, refresh, and verify the card is still in that list.
4. Remove access as the owner. Verify that the invited account can no longer open the board.

## Use labels

Run [migration 005](../database/migrations/005_workspace_labels.sql) after migration 004. Open a board and choose **Manage labels** to create, rename, recolor, or delete its labels. Board members can apply or remove existing labels from a card using **Labels**. Use **Filter by label** to show matching cards across the board. Labels stay attached when you move a card.

The **Workspaces** section in **Admin dashboard** controls the navigation link and label controls for all users. These preferences affect presentation. Board membership and access are still managed by board owners.
