=== Webhook Publisher ===
Contributors: Maistik Studio
Tags: webhook, synchronization, content sync, Zapier, Integromat, Make, Pabbly
Requires at least: 5.0
Tested up to: 6.6
Requires PHP: 7.0
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Webhook Publisher automatically sends details of newly published posts to any third-party webhook-capable service such as Zapier, Make (Integromat), Pabbly, and more. Simplify content distribution across multiple platforms by automatically posting your article's data whenever it transitions from any status to "published".

== Description ==

**Webhook Publisher** is a lightweight yet powerful WordPress plugin that ensures each newly published post is instantly transmitted to a specified webhook endpoint. Once the post transitions to "publish," the plugin compiles essential data about the post and sends it to the configured URL. Track and troubleshoot calls conveniently through a built-in logging system in your WordPress dashboard.

**Key Features:**

- **Automated Webhook Trigger on Publish**  
  - Fires when a post or page changes status from non-published to "published."
  - Sends essential post details (e.g., Title, Content, Permalink, Date, Author, Post ID).

- **Single Webhook URL Configuration**  
  - Easily set or update the target URL via a user-friendly settings page.

- **Error Handling and Logging**  
  - Logs all webhook delivery attempts, including responses or error messages.
  - Access logs directly from the admin dashboard for quick troubleshooting.

- **Simple Configuration**  
  - No complicated setup required. Just enter your webhook URL, and you’re ready to go.
  
*Please note:* By default, the plugin only sends data when a post/page is **first published**. It does **not** fire for updates to already-published posts or for deleted/trashed posts unless you modify the code or extend the plugin.

== Installation ==

1. **Upload the Plugin:**
   - Upload the entire `webhook-publisher` folder to the `/wp-content/plugins/` directory.

2. **Activate the Plugin:**
   - Activate the plugin through the **Plugins** menu in WordPress.

3. **Configure Settings:**
   - Navigate to **Settings > Webhook Publisher** to configure your single webhook URL.
   - Publish a new post to see the webhook data in action.

== Frequently Asked Questions ==

= How do I change or remove the webhook URL? =

Visit **Settings > Webhook Publisher** in your WordPress admin. Update or remove the URL in the **Webhook URL** field, then save your changes.

= Does this plugin handle post updates or deletions? =

Currently, the plugin fires only when a post transitions from a non-published status to **published**. It does **not** send data on post updates or deletions unless you customize the code to hook into those events.

= Where can I view the logs? =

Go to **Settings > Webhook Publisher > Logs** in your WordPress admin. You’ll find records of all post publish events and any success or error responses returned by the remote webhook endpoint.

= What post data gets sent to the webhook? =

By default, the plugin sends:
- Post ID
- Post Title
- Post Content (HTML)
- Permalink
- Publish Date
- Author (display name)

You can customize or extend the data by modifying the `send_webhook_on_publish` method within the plugin code.

= Does it work with custom post types? =

Yes. If you register custom post types that behave like typical posts (i.e., support publishing), the plugin will send webhook data when those custom post types transition to **publish** status as well.

== Screenshots ==

1. **Settings Page:** Enter your webhook endpoint URL to automatically send post data on publish.
2. **Logs Page:** Monitor all attempts to send data and view any error responses or success confirmations.

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release. No upgrades available yet.
