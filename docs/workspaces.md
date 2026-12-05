# Workspaces and shared boards

Run `database/migrations/003_workspaces.sql` in the existing TaskFlow Supabase project after migrations 001 and 002. Sign in and choose **Workspaces** on the personal dashboard.

1. Create a workspace, then create a board inside it. Every new board starts with **To Do**, **Doing**, and **Done**.
2. Use **Add a list** or **Rename list** to adapt the board. Add cards inside a list, open **Edit card** to update or delete one, and use **Move to** to move a card to another list.
3. To share a board, its owner enters the email of a confirmed TaskFlow user under **Share board**. The user will see that board in **Workspaces**. The owner can remove access from the same panel.

Members can add and rename lists and manage cards on boards shared with them. The workspace owner can create boards and manage board membership. Personal tasks are still available under **My tasks**. Board cards use separate storage and permissions.

## Verify with two accounts

1. Create a workspace and two boards as the owner. Share only the first board.
2. As the invited account, confirm the shared board appears and the other board stays inaccessible, including by direct URL.
3. Add and edit a card, move it to **Doing**, refresh, and verify the card is still in that list.
4. Remove access as the owner. Verify that the invited account can no longer open the board.
