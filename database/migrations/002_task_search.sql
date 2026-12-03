begin;

alter table taskflow_private.dashboard_settings
    add column if not exists show_search boolean not null default true;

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
        show_search = coalesce((visibility->>'show_search')::boolean, show_search)
    where singleton;
    return jsonb_build_object('saved', true);
end;
$$;

notify pgrst, 'reload schema';
commit;
