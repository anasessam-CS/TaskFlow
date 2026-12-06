begin;

create or replace function public.taskflow_delete_empty_list(target_board uuid, target_list uuid)
returns jsonb
language plpgsql security definer set search_path = ''
as $$
declare
    actor uuid := auth.uid();
    board_owner uuid;
begin
    if actor is null then raise insufficient_privilege; end if;

    -- Use the same board lock as card creation, card moves, and member removal.
    select w.owner_id into board_owner
    from taskflow_private.boards b join taskflow_private.workspaces w on w.id = b.workspace_id
    where b.id = target_board for update of b;
    if board_owner is null or not taskflow_private.can_view_board(target_board, actor, board_owner) then
        raise insufficient_privilege;
    end if;

    delete from taskflow_private.board_lists l
    where l.id = target_list and l.board_id = target_board
      and not exists (
          select 1 from taskflow_private.board_cards c
          where c.board_id = target_board and c.list_id = target_list
      );
    if not found then
        if exists (select 1 from taskflow_private.board_lists where id = target_list and board_id = target_board) then
            raise exception using errcode = 'P0001', message = 'Move the cards before deleting this list.';
        end if;
        raise no_data_found;
    end if;
    return jsonb_build_object('board_id', target_board);
end;
$$;

revoke all on function public.taskflow_delete_empty_list(uuid, uuid) from public, anon, authenticated;
grant execute on function public.taskflow_delete_empty_list(uuid, uuid) to authenticated;

notify pgrst, 'reload schema';
commit;
