begin;

create table taskflow_private.workspaces (
    id uuid primary key default gen_random_uuid(),
    owner_id uuid not null references auth.users(id) on delete cascade,
    name text not null check (char_length(btrim(name)) between 1 and 80)
);
create table taskflow_private.boards (
    id uuid primary key default gen_random_uuid(),
    workspace_id uuid not null references taskflow_private.workspaces(id) on delete cascade,
    name text not null check (char_length(btrim(name)) between 1 and 80)
);
create table taskflow_private.board_members (
    board_id uuid references taskflow_private.boards(id) on delete cascade,
    user_id uuid references auth.users(id) on delete cascade,
    primary key (board_id, user_id)
);
create table taskflow_private.board_lists (
    id uuid primary key default gen_random_uuid(),
    board_id uuid not null references taskflow_private.boards(id) on delete cascade,
    name text not null check (char_length(btrim(name)) between 1 and 80),
    position bigint generated always as identity,
    unique (board_id, id)
);
create table taskflow_private.board_cards (
    id uuid primary key default gen_random_uuid(),
    board_id uuid not null,
    list_id uuid not null,
    title text not null check (char_length(btrim(title)) between 1 and 120),
    description text not null default '' check (char_length(description) <= 2000),
    position bigint generated always as identity,
    foreign key (board_id, list_id) references taskflow_private.board_lists(board_id, id) on delete cascade
);
create index on taskflow_private.workspaces (owner_id);
create index on taskflow_private.boards (workspace_id);
create index on taskflow_private.board_members (user_id);
create index on taskflow_private.board_lists (board_id, position);
create index on taskflow_private.board_cards (board_id, list_id, position);
alter table taskflow_private.workspaces enable row level security;
alter table taskflow_private.boards enable row level security;
alter table taskflow_private.board_members enable row level security;
alter table taskflow_private.board_lists enable row level security;
alter table taskflow_private.board_cards enable row level security;
revoke all on all tables in schema taskflow_private from public, anon, authenticated;

create function taskflow_private.can_view_board(target uuid, actor uuid, owner uuid)
returns boolean language sql stable set search_path = ''
as $$
    select actor = owner or exists (
        select 1 from taskflow_private.board_members m where m.board_id = target and m.user_id = actor
    );
$$;
revoke all on function taskflow_private.can_view_board(uuid, uuid, uuid) from public, anon, authenticated;

create function public.taskflow_workspaces(selected_board uuid default null)
returns jsonb language plpgsql stable security definer set search_path = ''
as $$
declare
    actor uuid := auth.uid();
    result jsonb;
    details jsonb;
begin
    if actor is null then raise insufficient_privilege; end if;
    select coalesce(jsonb_agg(jsonb_build_object(
        'id', w.id, 'name', w.name, 'owned', w.owner_id = actor,
        'boards', coalesce((
            select jsonb_agg(jsonb_build_object('id', b.id, 'name', b.name) order by b.name, b.id)
            from taskflow_private.boards b where b.workspace_id = w.id
              and taskflow_private.can_view_board(b.id, actor, w.owner_id)
        ), '[]'::jsonb)
    ) order by w.name, w.id), '[]'::jsonb) into result
    from taskflow_private.workspaces w
    where w.owner_id = actor or exists (
        select 1 from taskflow_private.boards b
        join taskflow_private.board_members m on m.board_id = b.id
        where b.workspace_id = w.id and m.user_id = actor
    );

    if selected_board is not null then
        select jsonb_build_object(
            'id', b.id, 'name', b.name, 'owned', w.owner_id = actor,
            'workspace', w.name,
            'lists', coalesce((
                select jsonb_agg(jsonb_build_object(
                    'id', l.id, 'name', l.name,
                    'cards', coalesce((
                        select jsonb_agg(jsonb_build_object('id', c.id, 'title', c.title, 'description', c.description)
                                         order by c.position)
                        from taskflow_private.board_cards c where c.board_id = b.id and c.list_id = l.id
                    ), '[]'::jsonb)
                ) order by l.position)
                from taskflow_private.board_lists l where l.board_id = b.id
            ), '[]'::jsonb),
            'members', case when w.owner_id = actor then coalesce((
                select jsonb_agg(jsonb_build_object('id', u.id, 'email', u.email) order by u.email, u.id)
                from taskflow_private.board_members m join auth.users u on u.id = m.user_id
                where m.board_id = b.id
            ), '[]'::jsonb) else '[]'::jsonb end
        ) into details
        from taskflow_private.boards b join taskflow_private.workspaces w on w.id = b.workspace_id
        where b.id = selected_board and taskflow_private.can_view_board(b.id, actor, w.owner_id);
    end if;
    return jsonb_build_object('workspaces', result, 'board', details);
end;
$$;

create function public.taskflow_board_action(operation text, payload jsonb)
returns jsonb language plpgsql security definer set search_path = ''
as $$
declare
    actor uuid := auth.uid();
    owner uuid;
    target_board uuid := nullif(payload->>'board_id', '')::uuid;
    target_list uuid := nullif(payload->>'list_id', '')::uuid;
    target_card uuid := nullif(payload->>'card_id', '')::uuid;
    target_workspace uuid := nullif(payload->>'workspace_id', '')::uuid;
    target_member uuid;
    label text := btrim(coalesce(payload->>'name', ''));
begin
    if actor is null then raise insufficient_privilege; end if;
    if operation = 'create_workspace' then
        insert into taskflow_private.workspaces (owner_id, name) values (actor, label);
        return jsonb_build_object('board_id', null);
    end if;
    if operation = 'create_board' then
        perform 1 from taskflow_private.workspaces where id = target_workspace and owner_id = actor;
        if not found then raise insufficient_privilege; end if;
        insert into taskflow_private.boards (workspace_id, name)
        values (target_workspace, label) returning id into target_board;
        insert into taskflow_private.board_lists (board_id, name)
        values (target_board, 'To Do'), (target_board, 'Doing'), (target_board, 'Done');
        return jsonb_build_object('board_id', target_board);
    end if;

    -- Serialize actions per board, including member removal, before checking membership.
    select w.owner_id into owner
    from taskflow_private.boards b join taskflow_private.workspaces w on w.id = b.workspace_id
    where b.id = target_board for update of b;
    if owner is null or not taskflow_private.can_view_board(target_board, actor, owner) then
        raise insufficient_privilege;
    end if;
    if operation in ('add_member', 'remove_member') and actor <> owner then
        raise insufficient_privilege;
    end if;

    case operation
        when 'add_list' then
            insert into taskflow_private.board_lists (board_id, name) values (target_board, label);
        when 'rename_list' then
            update taskflow_private.board_lists set name = label where id = target_list and board_id = target_board;
        when 'add_card' then
            insert into taskflow_private.board_cards (board_id, list_id, title, description)
            values (target_board, target_list, label, coalesce(payload->>'description', ''));
        when 'edit_card' then
            update taskflow_private.board_cards
            set title = label, description = coalesce(payload->>'description', '')
            where id = target_card and board_id = target_board;
        when 'move_card' then
            update taskflow_private.board_cards set list_id = target_list
            where id = target_card and board_id = target_board;
        when 'delete_card' then
            delete from taskflow_private.board_cards where id = target_card and board_id = target_board;
        when 'add_member' then
            select id into target_member from auth.users
            where lower(email) = lower(btrim(payload->>'email')) and email_confirmed_at is not null
            order by id limit 1;
            if target_member is null or target_member = actor then
                raise exception using errcode = 'P0002', message = 'Enter a confirmed TaskFlow account other than your own.';
            end if;
            insert into taskflow_private.board_members values (target_board, target_member)
            on conflict do nothing;
        when 'remove_member' then
            delete from taskflow_private.board_members
            where board_id = target_board and user_id = nullif(payload->>'member_id', '')::uuid;
        else
            raise invalid_parameter_value;
    end case;
    if not found and operation <> 'add_member' then
        raise no_data_found;
    end if;
    return jsonb_build_object('board_id', target_board);
end;
$$;

revoke all on function public.taskflow_workspaces(uuid) from public, anon, authenticated;
revoke all on function public.taskflow_board_action(text, jsonb) from public, anon, authenticated;
grant execute on function public.taskflow_workspaces(uuid) to authenticated;
grant execute on function public.taskflow_board_action(text, jsonb) to authenticated;
notify pgrst, 'reload schema';
commit;
