# MemberSuite EBAA

Visitors sign in with their MemberSuite email and password. The plugin links that person to a WordPress user, and content marked **Members Only** is limited to people who currently receive member benefits. Password recovery sends MemberSuite’s own reset email.

## Setup

An administrator with the `manage_options` capability completes this once.

1. Activate the plugin.
2. Create a published page for sign-in and place this shortcode in the content:

```
 [msebaa_sso_login]
```

1. Open **Settings → MemberSuite EBAA** and save the connection:

| Field                 | What to enter                                                                                                                       |
| --------------------- | ----------------------------------------------------------------------------------------------------------------------------------- |
| **Association ID**    | The association GUID from MemberSuite (typically 36 characters with hyphens). Required for password-reset emails.                   |
| **Association Key**   | The numeric partition key used in MemberSuite REST URLs. This is not the association GUID.                                          |
| **API user email**    | Email of a dedicated MemberSuite API user. This is not a member’s sign-in.                                                          |
| **API user password** | Password for that API user. Leave the field blank on later saves to keep the stored password. The form never shows the saved value. |
| **Login page**        | The published page that contains `[msebaa_sso_login]`. Theme login links and members-only “Sign in” links use this page.            |
| **HTTP timeout**      | Seconds to wait on MemberSuite requests. Allowed range is 5–30. The default is 15.                                                  |

1. Optionally create a second page with `[msebaa_password_reset]` if you want a standalone reset form. The sign-in page already includes a **Forgot password?** panel, so a second page is only needed when the reset form should live on its own.

Sign-in needs the Association Key. Password reset also needs the Association ID, API user email, and API user password. Until those four values are saved, the reset form tells the visitor that reset is temporarily unavailable.

Saving a changed API user email or password signs in to MemberSuite with those credentials. The settings screen then confirms that the connection succeeded, or reports that it failed. Other setting changes do not make that call. A blank password keeps the stored password and is not treated as a change.

## Shortcodes

Anyone who can publish shortcodes can place these in post or page content.

### `[msebaa_sso_login]`

The member sign-in form: email, password, and a **Sign in** button. Styles load only on pages that render this shortcode.

| Attribute  | Description                                                                            |
| ---------- | -------------------------------------------------------------------------------------- |
| `redirect` | Optional local URL to open after a successful sign-in. Off-site addresses are ignored. |

```
[msebaa_sso_login]
[msebaa_sso_login redirect="https://example.org/members/"]
```

When the visitor is already signed in, the form is replaced with “You are already signed in.” A **Forgot password?** disclosure on the same embed reveals the reset form, whether or not the visitor is signed in.

If the theme sends someone here with `msebaa_redirect` (see `msebaa_get_login_url()`), that return address is used when the shortcode itself has no `redirect` attribute.

### `[msebaa_password_reset]`

A standalone email form that asks MemberSuite to send its password-reset email. It has no attributes. It works for signed-in and signed-out visitors, and it does not change the current WordPress session.

```
[msebaa_password_reset]
```

The form stays on the same page and shows one of these messages:

- **Please enter a valid email address.**
- **If an account exists for that email address, password reset instructions have been sent.** The same sentence is shown when the visitor has submitted too many requests, so the form does not reveal whether an account exists.
- **Password reset is temporarily unavailable. Please try again later.** Shown when the API account is not configured or MemberSuite cannot be reached.

## Members-only content

Editors mark individual posts, pages, custom post type items (such as Resources), and media files.

### Posts, pages, and custom post types

In the editor sidebar, open the **Members Only** box and check **Members Only**. Site administrators can still open the item.

From the admin list (**Posts**, **Pages**, or a custom post type), hover a row, click **Quick Edit**, check or clear **Members Only**, then click **Update**. The checkbox appears whatever columns are shown. Bulk Edit does not change the flag.

The **Members Only** column shows which items are marked. On a list screen that uses a saved Admin Columns Pro layout, the column appears only after it is added to that layout.

The box appears on every public post type that has an admin screen, so custom post types added later get it automatically.   Media files use their own checkbox, described below. A developer can change the list with the `msebaa_members_only_post_types` filter:

```php
add_filter( 'msebaa_members_only_post_types', function ( array $types ): array {
	return array_diff( $types, array( 'product' ) ); // No Members Only box on products.
} );
```

A type removed this way is no longer gated, even if an item of that type was marked Members Only earlier.

WordPress administrators and editors always count as receiving member benefits. That stays true when they are not linked to MemberSuite, and when a later sign-in reports benefits as false. Sign-in does not change their administrator or editor role.

| Who is viewing the single item                                               | What they see                                                                                                                                          |
| ---------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------------------------------------------------ |
| Signed-in member currently receiving benefits, including administrators and editors | The full content                                                                                                                                       |
| Everyone else, including a signed-in person whose benefits are false/unknown | The body is replaced with the Content Denial Message (default: “This content is for logged-in members only.”) and a **Sign in** link back to this item |

Archive, search, and feed listings are left as the theme renders them. Titles and excerpts of members-only items can appear there. The restriction applies when the single item is opened.

The REST API follows the same rule. For a members-only item, people who cannot view it get an empty `content` and `excerpt`, marked `"protected": true`, from `/wp-json/wp/v2/...`. The Yoast SEO `yoast_head` and `yoast_head_json` fields are removed from those responses too, because Yoast can build `og:description` from the body. People who can edit the item get the full response, so the block editor keeps working.

Templates should print the body with `the_content()`. The plugin replaces restricted content on that filter. **Anything a template prints outside `the_content()`, such as ACF or other custom fields, is not hidden automatically.** Wrap it with `msebaa_can_view()` (see [Theme helpers](#theme-helpers)):

```php
if ( msebaa_can_view() ) {
	the_field( 'resource_summary' );
} else {
	echo msebaa_get_denial_message();  
}
```

Files chosen in a file field are protected separately when the file itself is marked Members Only.


### Media

Mark a file from the Media Library or the attachment edit screen. There is one **Members Only** checkbox, in the attachment details. The Edit Media screen does not add a second checkbox in the sidebar.

Check **Members Only** and save. The plugin moves that file, including resized and scaled copies, out of `wp-content/uploads` into a private folder next to the WordPress directory. The public uploads address no longer points at a file. The **File URL** field changes to a download link on the site, shaped like `/?msebaa_download=123`.

**Use that File URL when inserting the file**. If a post, page, or public custom post type item already contains the old uploads address, saving the checkbox rewrites those stored links to the download link. Rendered content does the same for any uploads address that is still present. Clearing the checkbox moves the files back to `wp-content/uploads` and points those links at the public file again.

Files that were marked Members Only before this protection was in place stay in `wp-content/uploads` until an editor opens the file and clicks **Update** once. That save moves them.

If the private folder cannot be written, the checkbox is not saved and an admin error explains that the file is still public.

| Who requests the file                                                                                   | What happens                                                                                                                                        |
| ------------------------------------------------------------------------------------------------------- | --------------------------------------------------------------------------------------------------------------------------------------------------- |
| Signed-in member currently receiving benefits, including administrators and editors                     | The file downloads                                                                                                                                  |
| Everyone else, including a signed-out visitor or a signed-in person whose benefits are false or unknown | Redirect to the configured login page with “This file is not accessible to non-members.” After a successful member sign-in, they return to the file |

The same redirect applies to the attachment permalink, the old uploads address, a resized copy, and the download link. The response does not include the file. Uninstalling the plugin moves privately stored files back to `wp-content/uploads` and does not delete the media items.

## Theme helpers

Themes read membership through these helper functions. They are the supported API. Call them after `init`, in any template. They do not print output, stop the request, or contact MemberSuite. When membership is unknown they return the default listed below.

### `msebaa_is_user_logged_in(): bool`

True when any WordPress session is active, whether or not it is linked to MemberSuite. Default: `false`.

After `init`, this returns the same value as WordPress `is_user_logged_in()`. Use the plugin helper when the template might run before `init`, or when the rest of the template already uses these helpers. Before `init` it returns `false`, while `is_user_logged_in()` can already see the auth cookie. After `init`, `is_user_logged_in()` is enough for a plain session check. A signed-in administrator or subscriber is true here as well; member benefits are `msebaa_is_member()`.

```php
if ( msebaa_is_user_logged_in() ) {
	echo '<a href="' . esc_url( msebaa_get_logout_url() ) . '">' . esc_html__( 'Sign out', 'your-theme' ) . '</a>';
}
```

### `msebaa_is_member(): bool`

True when the visitor is signed in **and** currently receiving member benefits. Administrators and editors are true even when MemberSuite benefits are missing or false. Default: `false`.

```php
if ( msebaa_is_member() ) {
	echo esc_html__( 'Member resources', 'your-theme' );
}
```

### `msebaa_receives_member_benefits(): bool`

The ReceivesMemberBenefits flag for the current user. Administrators and editors are always `true`: the plugin stores that flag as true and does not replace it when MemberSuite reports false. Default: `false` when signed out, or when a non-staff user’s flag is missing. This is the same check the content gate uses.

```php
$show_membership_notice = msebaa_is_user_logged_in() && ! msebaa_receives_member_benefits();
```

### `msebaa_get_current_member(): ?array`

The linked member snapshot, or `null` when nobody linked is signed in.

| Key                        | Type                                      |
| -------------------------- | ----------------------------------------- |
| `owner_id`                 | `string` — MemberSuite Individual ID      |
| `email`                    | `string`                                  |
| `first_name`               | `string`                                  |
| `last_name`                | `string`                                  |
| `job_title`                | `string` — Individual title, or empty     |
| `receives_member_benefits` | `bool`                                    |
| `membership_id`            | `string` — may be empty                   |
| `primary_organization`     | `string` — organization name, or empty    |
| `membership_type`          | `string` — membership type name, or empty |
| `membership_expiration`    | `string` — `Y-m-d`, or empty              |
| `wp_user_id`               | `int`                                     |
| `last_synced`              | `string` — GMT datetime, or empty         |

```php
$member = msebaa_get_current_member();

if ( null !== $member ) {
	echo esc_html( $member['first_name'] . ' ' . $member['last_name'] );
}
```

### `msebaa_get_member_field( string $key ): string`

One string from that snapshot. Allowed keys: `owner_id`, `email`, `first_name`, `last_name`, `job_title`, `membership_id`, `primary_organization`, `membership_type`, `membership_expiration`, `last_synced`. Any other key, a signed-out visitor, or a missing field returns `''`.

```php
$first_name = msebaa_get_member_field( 'first_name' );
```

### `msebaa_get_login_url( string $redirect = '' ): string`

URL of the login page chosen in settings. A local `$redirect` is appended as `msebaa_redirect` so sign-in can return there. Off-site redirects are dropped. Default: the home URL when the login page is unset or unpublished.

```php
$login_url = msebaa_get_login_url( get_permalink() );
```

### `msebaa_get_logout_url( string $redirect = '' ): string`

WordPress logout URL. An optional local `$redirect` is where the visitor lands after signing out. Anything off-site is ignored and logout returns home.

```php
$logout_url = msebaa_get_logout_url( home_url( '/' ) );
```

### `msebaa_can_view( int $post_id = 0 ): bool`

True when the visitor may see the item: it is not marked Members Only, or the visitor is a site administrator, or the visitor receives member benefits. Defaults to the current post in the loop. Use it to hide template output that is printed outside `the_content()`. Default: `true` when no item is found.

### `msebaa_get_denial_message( int $post_id = 0 ): string`

The same escaped HTML that replaces a restricted body: the Content Denial Message and a **Sign in** link back to the item (or **Sign out** for a signed-in person without benefits). Defaults to the current post in the loop. Default: `''` when no item is found.

```php
if ( ! msebaa_can_view() ) {
	echo msebaa_get_denial_message(); // phpcs:ignore WordPress.Security.EscapeOutput -- Escaped markup.
}
```

### Sample login header greeting with helpers

```php
<?php
if ( msebaa_is_member() ) {
	printf(
		'<p>%s</p>',
		esc_html(
			sprintf(
				/* translators: %s: member first name */
				__( 'Welcome back, %s.', 'your-theme' ),
				msebaa_get_member_field( 'first_name' )
			)
		)
	);
	printf(
		'<a href="%s">%s</a>',
		esc_url( msebaa_get_logout_url( home_url( '/' ) ) ),
		esc_html__( 'Sign out', 'your-theme' )
	);
} else {
	printf(
		'<a href="%s">%s</a>',
		esc_url( msebaa_get_login_url( get_permalink() ) ),
		esc_html__( 'Sign in', 'your-theme' )
	);
}
?>
```

## Styling the forms

The plugin ships a small layout stylesheet and leaves colors and type to the theme. Target these classes:

| Class                         | Element                                    |
| ----------------------------- | ------------------------------------------ |
| `.msebaa-sso-form`            | Sign-in wrapper                            |
| `.msebaa-sso-form--signed-in` | Wrapper when a session already exists      |
| `.msebaa-sso-form__error`     | Sign-in error                              |
| `.msebaa-sso-form__forgot`    | **Forgot password?** disclosure            |
| `.msebaa-password-reset`      | Reset form                                 |
| `.msebaa-members-only`        | Denial message on a locked item            |
| `.msebaa-media-denied`        | Denial message after a locked file request |

## Sign-in behavior

- A linked member cannot sign in with a WordPress password at `wp-login.php`.
- On first successful sign-in the plugin creates or reuses a WordPress user and stores the MemberSuite profile. A person who receives member benefits is given the **Member** role (the same capabilities as Subscriber). Privileged accounts, including administrators, are not switched to that role.
- A failed sign-in stays on the form with a generic message. MemberSuite error text is not shown.
- If MemberSuite cannot be reached, sign-in fails and the form says the membership service is temporarily unavailable. People who are already signed in keep browsing. Helpers and members-only checks use the last synced snapshot and do not call MemberSuite while the page renders.
