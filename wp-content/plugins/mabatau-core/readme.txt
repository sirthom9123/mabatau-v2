=== Mabatau Core ===
Requires at least: 6.6
Tested up to: 7.1
Requires PHP: 8.0
Stable tag: 0.1.4
License: Proprietary

Site functionality for mabataugroup.co.za.

== Description ==

* Enquiry form: shortcode [mabatau_enquiry]. Entries are saved privately (admins only) and emailed to the address in Settings > Mabatau.
* Milestones: the story on Our journey ([mabatau_timeline]) and the short list on Home ([mabatau_milestones]).
* Projects: /projects/ stays a 404 until the first project is published.
* SEO fields, Open Graph, Organization data, 301 redirects from the old site, hardening.
* Site setup: Settings > Mabatau > Run site setup.

Email goes through SMTP. In wp-config.php only, never in the repo:

  define( 'MABATAU_SMTP_HOST', '...' );
  define( 'MABATAU_SMTP_USER', '...' );  // the full email address; mail is sent from it
  define( 'MABATAU_SMTP_PASS', '...' );
  define( 'MABATAU_SMTP_PORT', 465 );    // or 587; always encrypted

Or through Resend, if no SMTP setting is present:

  define( 'MABATAU_RESEND_API_KEY', '...' );
  define( 'MABATAU_RESEND_FROM_EMAIL', '...' );  // on a domain verified in Resend

== Changelog ==

= 0.1.4 =
* Optional private login address: set MABATAU_LOGIN_KEY in wp-config.php.

= 0.1.3 =
* Email can go through SMTP.
* A failed enquiry email shows the reason on the enquiry.
* Privacy policy no longer names Resend.

= 0.1.2 =
* Corrected the contact email address, also on pages that already exist.

= 0.1.1 =
* Enquiry form: a quick correction is no longer dropped, and pages with the form are never cached.
* Login names no longer show in author pages, search, feeds or oEmbed.
* Site setup skips pages that are in the Trash.
* The School of Excellence redirect goes to mse-training.co.za.

= 0.1.0 =
* First build.
