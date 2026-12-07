begin;

alter table taskflow_private.dashboard_settings
    add column if not exists show_workspaces boolean not null default true,
    add column if not exists show_board_labels boolean not null default true;

create or replace function public.taskflow_save_dashboard(visibility jsonb)
returns jsonb
language plpgsql security definer set search_path = ''
as $$
begin
    if not exists (select 1 from taskflow_private.admins where user_id = auth.uid()) then
        raise insufficient_privilege using message = 'Administrator access required';
    end if;

    update taskflow_private.dashboard_settings
    set show_stats = (visibility->>'show_stats')::boolean,
        show_tasks = (visibility->>'show_tasks')::boolean,
        show_create = (visibility->>'show_create')::boolean,
        show_edit = (visibility->>'show_edit')::boolean,
        show_delete = (visibility->>'show_delete')::boolean,
        show_status_change = (visibility->>'show_status_change')::boolean,
        show_description = (visibility->>'show_description')::boolean,
        show_dates = (visibility->>'show_dates')::boolean,
        show_search = coalesce((visibility->>'show_search')::boolean, show_search),
        show_workspaces = coalesce((visibility->>'show_workspaces')::boolean, show_workspaces),
        show_board_labels = coalesce((visibility->>'show_board_labels')::boolean, show_board_labels)
    where singleton;
    return jsonb_build_object('saved', true);
end;
$$;

create unique index if not exists board_cards_board_id_id on taskflow_private.board_cards (board_id, id);
create table if not exists taskflow_private.board_labels (
    id uuid primary key default gen_random_uuid(),
    board_id uuid not null references taskflow_private.boards(id) on delete cascade,
    name text not null check (char_length(btrim(name)) between 1 and 32),
    color text not null check (color in ('plum', 'blue', 'green', 'amber', 'rose', 'gray')),
    unique (board_id, id)
);
create unique index if not exists board_labels_unique_name on taskflow_private.board_labels (board_id, lower(name));
create table if not exists taskflow_private.board_card_labels (
    board_id uuid not null,
    card_id uuid not null,
    label_id uuid not null,
    primary key (board_id, card_id, label_id),
    foreign key (board_id, card_id) references taskflow_private.board_cards (board_id, id) on delete cascade,
    foreign key (board_id, label_id) references taskflow_private.board_labels (board_id, id) on delete cascade
);
create index if not exists board_card_labels_by_label on taskflow_private.board_card_labels (board_id, label_id);
alter table taskflow_private.board_labels enable row level security;
alter table taskflow_private.board_card_labels enable row level security;
revoke all on taskflow_private.board_labels, taskflow_private.board_card_labels from public, anon, authenticated;

create or replace function public.taskflow_board_labels(target_board uuid)
returns jsonb language plpgsql stable security definer set search_path = ''
as $$
declare
    actor uuid := auth.uid();
    board_owner uuid;
begin
    select w.owner_id into board_owner
    from taskflow_private.boards b join taskflow_private.workspaces w on w.id = b.workspace_id
    where b.id = target_board;
    if actor is null or board_owner is null or not taskflow_private.can_view_board(target_board, actor, board_owner) then
        raise insufficient_privilege;
    end if;
    return jsonb_build_object(
        'labels', coalesce((
            select jsonb_agg(jsonb_build_object('id', l.id, 'name', l.name, 'color', l.color) order by lower(l.name), l.id)
            from taskflow_private.board_labels l where l.board_id = target_board
        ), '[]'::jsonb),
        'assignments', coalesce((
            select jsonb_object_agg(a.card_id, a.labels) from (
                select card_id, jsonb_agg(label_id order by label_id) as labels
                from taskflow_private.board_card_labels where board_id = target_board group by card_id
            ) a
        ), '{}'::jsonb)
    );
end;
$$;

create or replace function public.taskflow_label_action(operation text, payload jsonb)
returns jsonb language plpgsql security definer set search_path = ''
as $$
declare
    actor uuid := auth.uid();
    target_board uuid := nullif(payload->>'board_id', '')::uuid;
    target_card uuid := nullif(payload->>'card_id', '')::uuid;
    target_label uuid := nullif(payload->>'label_id', '')::uuid;
    label_name text := btrim(coalesce(payload->>'name', ''));
    label_color text := payload->>'color';
    board_owner uuid;
begin
    select w.owner_id into board_owner
    from taskflow_private.boards b join taskflow_private.workspaces w on w.id = b.workspace_id
    where b.id = target_board for update of b;
    if actor is null or board_owner is null or not taskflow_private.can_view_board(target_board, actor, board_owner) then
        raise insufficient_privilege;
    end if;
    if operation in ('create_label', 'edit_label', 'delete_label') and actor <> board_owner then
        raise insufficient_privilege;
    end if;

    case operation
        when 'create_label' then
            insert into taskflow_private.board_labels (board_id, name, color) values (target_board, label_name, label_color);
        when 'edit_label' then
            update taskflow_private.board_labels set name = label_name, color = label_color
            where board_id = target_board and id = target_label;
            if not found then raise no_data_found; end if;
        when 'delete_label' then
            delete from taskflow_private.board_labels where board_id = target_board and id = target_label;
            if not found then raise no_data_found; end if;
        when 'attach_label' then
            insert into taskflow_private.board_card_labels (board_id, card_id, label_id)
            values (target_board, target_card, target_label) on conflict do nothing;
        when 'detach_label' then
            delete from taskflow_private.board_card_labels
            where board_id = target_board and card_id = target_card and label_id = target_label;
        else
            raise invalid_parameter_value;
    end case;
    return jsonb_build_object('board_id', target_board);
end;
$$;

revoke all on function public.taskflow_board_labels(uuid) from public, anon, authenticated;
revoke all on function public.taskflow_label_action(text, jsonb) from public, anon, authenticated;
grant execute on function public.taskflow_board_labels(uuid) to authenticated;
grant execute on function public.taskflow_label_action(text, jsonb) to authenticated;

notify pgrst, 'reload schema';
commit;
