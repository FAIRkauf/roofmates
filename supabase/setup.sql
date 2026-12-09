-- roofmates: Datenbank für echte Konten
-- In Supabase: SQL Editor -> New query -> alles einfügen -> Run.
-- Kann gefahrlos mehrmals ausgeführt werden.

-- 1) Öffentliche Profile (keine E-Mail-Adressen, die bleiben privat bei Supabase Auth)
create table if not exists public.profiles (
  id uuid primary key references auth.users (id) on delete cascade,
  username text not null unique check (username ~ '^[a-z0-9._]{3,20}$'),
  roles text[] not null default '{}',
  bio text not null default '' check (char_length(bio) <= 500),
  created_at timestamptz not null default now()
);

alter table public.profiles enable row level security;

drop policy if exists "Profile sind lesbar" on public.profiles;
create policy "Profile sind lesbar" on public.profiles
  for select using (true);

drop policy if exists "Eigenes Profil ändern" on public.profiles;
create policy "Eigenes Profil ändern" on public.profiles
  for update using ((select auth.uid()) = id) with check ((select auth.uid()) = id);

-- 2) Beim Registrieren automatisch ein Profil anlegen
create or replace function public.handle_new_user()
returns trigger
language plpgsql
security definer
set search_path = ''
as $$
begin
  insert into public.profiles (id, username, roles)
  values (
    new.id,
    lower(new.raw_user_meta_data ->> 'username'),
    coalesce(array(select jsonb_array_elements_text(coalesce(new.raw_user_meta_data -> 'roles', '[]'::jsonb))), '{}')
  );
  return new;
end;
$$;

drop trigger if exists on_auth_user_created on auth.users;
create trigger on_auth_user_created
  after insert on auth.users
  for each row execute function public.handle_new_user();

-- 3) Prüfen, ob ein Benutzername noch frei ist (wird beim Registrieren aufgerufen)
create or replace function public.username_available(u text)
returns boolean
language sql
stable
security definer
set search_path = ''
as $$
  select not exists (select 1 from public.profiles where username = lower(u));
$$;

revoke all on function public.username_available(text) from public;
grant execute on function public.username_available(text) to anon, authenticated;

-- 4) Eigenes Konto löschen (DSGVO: Recht auf Löschung)
create or replace function public.delete_my_account()
returns void
language plpgsql
security definer
set search_path = ''
as $$
begin
  if auth.uid() is null then
    raise exception 'Nicht angemeldet';
  end if;
  delete from auth.users where id = auth.uid();
end;
$$;

revoke all on function public.delete_my_account() from public, anon;
grant execute on function public.delete_my_account() to authenticated;
