begin;

-- Manage membership in the SQL Editor using the account's Supabase Auth UUID.
create schema if not exists taskflow_private;
revoke all on schema taskflow_private from public, anon, authenticated;

create table if not exists taskflow_private.admins (
    user_id uuid primary key references auth.users(id) on delete cascade
);

create table if not exists taskflow_private.dashboard_settings (
    singleton boolean primary key default true check (singleton),
    show_stats boolean not null default true,
    show_tasks boolean not null default true,
    show_create boolean not null default true,
    show_edit boolean not null default true,
    show_delete boolean not null default true,
    show_status_change boolean not null default true,
    show_description boolean not null default true,
    show_dates boolean not null default true
);
revoke all on all tables in schema taskflow_private from public, anon, authenticated;
insert into taskflow_private.dashboard_settings (singleton) values (true)
on conflict (singleton) do nothing;

create or replace function public.taskflow_dashboard()
returns jsonb
language sql stable security definer set search_path = ''
as $$
    select jsonb_build_object(
        'is_admin', exists (select 1 from taskflow_private.admins where user_id = auth.uid()),
        'visibility', to_jsonb(settings) - 'singleton'
    )
    from taskflow_private.dashboard_settings as settings
    where singleton and auth.uid() is not null;
$$;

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
        show_dates = (visibility->>'show_dates')::boolean
    where singleton;
    return jsonb_build_object('saved', true);
end;
$$;

create or replace function public.taskflow_accounts(page_offset integer default 0)
returns table (id uuid, full_name text, email text, registered_at timestamptz, confirmed boolean, is_admin boolean)
language plpgsql stable security definer set search_path = ''
as $$
begin
    if not exists (select 1 from taskflow_private.admins where user_id = auth.uid()) then
        raise insufficient_privilege using message = 'Administrator access required';
    end if;

    return query
    select u.id, u.raw_user_meta_data->>'full_name', u.email::text, u.created_at,
           u.email_confirmed_at is not null, a.user_id is not null
    from auth.users as u
    left join taskflow_private.admins as a on a.user_id = u.id
    order by u.created_at desc, u.id desc
    limit 51 offset greatest(page_offset, 0);
end;
$$;

revoke all on function public.taskflow_dashboard() from public, anon, authenticated;
revoke all on function public.taskflow_save_dashboard(jsonb) from public, anon, authenticated;
revoke all on function public.taskflow_accounts(integer) from public, anon, authenticated;
grant execute on function public.taskflow_dashboard() to authenticated;
grant execute on function public.taskflow_save_dashboard(jsonb) to authenticated;
grant execute on function public.taskflow_accounts(integer) to authenticated;

notify pgrst, 'reload schema';
commit;
