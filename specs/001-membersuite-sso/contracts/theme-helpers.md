# Contract: Theme Helper Functions

**Feature**: `001-membersuite-sso`  
**Audience**: Theme and template authors  
**Stability**: Public API — breaking changes require MAJOR version bump

Helpers are plain PHP functions, prefixed `msebaa_`, callable after WordPress `init`. They MUST NOT echo, die, or throw. On failure or missing member they return the documented safe default.

## `msebaa_is_user_logged_in(): bool`

True when a WordPress user session is active (MemberSuite-linked or not).

**Default**: `false`

## `msebaa_is_member(): bool`

True when the current user is signed in and currently receives member benefits (`receivesMemberBenefits`), based on cached/synced meta. WordPress administrators and editors are **always** true, including when they are not linked to MemberSuite or when MemberSuite reports benefits as false. Sync stores `true` for those roles and does not replace it.

**Default**: `false`

## `msebaa_receives_member_benefits(): bool`

Cached benefits flag for the current user. Administrators and editors are always `true`; a false MemberSuite value is not written over that flag.

**Default**: `false` (signed out, or a non-staff user whose flag is unknown)

## `msebaa_get_current_member(): ?array`

Associative array when a linked session exists:

```php
array(
	'owner_id'                   => string, // MemberSuite Individual GUID
	'email'                      => string,
	'first_name'                 => string,
	'last_name'                  => string,
	'job_title'                  => string, // Individual Title, or ''
	'receives_member_benefits'   => bool,
	'membership_id'              => string, // may be ''
	'primary_organization'       => string, // organization name, or ''
	'membership_type'            => string, // membership type name, or ''
	'membership_expiration'      => string, // Y-m-d, or ''
	'wp_user_id'                 => int,
	'last_synced'                => string, // GMT datetime or ''
)
```

**Default**: `null`

## `msebaa_get_member_field( string $key ): string`

Returns a string field from the current member snapshot. Allowed keys: `owner_id`, `email`, `first_name`, `last_name`, `job_title`, `membership_id`, `primary_organization`, `membership_type`, `membership_expiration`, `last_synced`. Unknown keys return `''`.

**Default**: `''`

## `msebaa_get_login_url( string $redirect = '' ): string`

URL of the configured login page. If `$redirect` is a local URL, it is appended as a safe return argument (`msebaa_redirect`).

**Default**: `home_url( '/' )` if login page unset

## `msebaa_get_logout_url( string $redirect = '' ): string`

WordPress logout URL via `wp_logout_url()`, with optional local redirect.

**Default**: logout URL targeting home

## Non-goals

- No direct MemberSuite HTTP from themes
- No access to internal `Msebaa_*` client classes as public API

## `msebaa_can_view( int $post_id = 0 ): bool`

True when the item is not members-only, or the requester passes the members-only entitlement predicate. `$post_id` defaults to the current loop post.

**Default**: `true` (no item, so nothing to restrict)

## `msebaa_get_denial_message( int $post_id = 0 ): string`

Escaped denial markup (Content Denial Message plus Sign in / Sign out link) for the item. Does not echo. `$post_id` defaults to the current loop post.

**Default**: `''`
