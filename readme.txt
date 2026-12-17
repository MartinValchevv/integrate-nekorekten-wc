=== Integrate nekorekten.com for WooCommerce ===
Contributors: martinvalchev
Donate link: https://linktr.ee/martinvalchev
Tags: woocommerce, fraud, cash on delivery, blacklist, nekorekten
Requires at least: 5.3
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.0
License: GPLv2 or later
License URI: http://www.gnu.org/licenses/gpl-2.0.html

Integrate nekorekten.com for WooCommerce check customers for negative reviews, facilitates order checks and provide email alerts for negative reviews.

== Description ==

Integrate nekorekten.com for WooCommerce is an invaluable plugin that empowers businesses to foster a secure and trustworthy online shopping environment. With its seamless integration, merchants can effortlessly verify customers' reputation, gaining valuable insights to make informed decisions. Beyond reputation checks, the plugin facilitates reporting of incorrect customers, contributing to a safer digital community. Simplifying order processing, it efficiently evaluates customer credibility, saving time and enhancing customer satisfaction. Moreover, email notifications promptly update merchants about new orders with negative reviews, ensuring proactive responses. By harnessing the power of data-driven decisions, this plugin enables businesses to optimize their offerings and build long-lasting relationships with their valued customers.

The options for this plugin include:

*   Customer review check: Easily verify your customers' reputation by checking for negative reviews on nekorekten.com.
*   Report incorrect customers: Actively participate in maintaining a safer online community by reporting potentially incorrect customers through the plugin.
*   Email notifications: Stay informed with email alerts, receiving instant updates about new orders with negative reviews.
*   Hold risky orders: Orders from customers with reports can be put "On hold" automatically (all orders or cash on delivery only), so they are not shipped by mistake.
*   Reports with photos: Report a customer in a few clicks with quick reasons, and attach photos such as a returned parcel.
*   Manage your reports: See every report sent from your shop, correct the text or delete it.
*   Orders filter: Show only orders from customers with reports, without reports or not checked yet.
*   Customizable settings: Adjust the plugin's settings to fit your specific needs and preferences for a personalized experience.
*   User-Friendly interface: Enjoy a user-friendly interface that makes it easy to navigate and utilize all the plugin's features.

The helper libraries plugin uses the following:

*   [SweetAlert2 v11.4.8](https://sweetalert2.github.io/)
*   [International Telephone Input](https://intl-tel-input.com/)

== External services ==

This plugin connects to the [nekorekten.com API](https://nekorekten.com/bg/api/doc) to search for and send reports about customers. Nothing is sent until you add your API key in the settings.

*   When a new order is placed, when you open an order in the admin, when you click "Check again" and (if enabled) when the "New order" admin email is sent, the order's billing email and billing phone are sent to nekorekten.com to search for reports. Results are cached for one hour to stay within the API limits.
*   When you send a report from an order, the data you enter in the report form (name, phone, email, website, Facebook URL and description) is sent to nekorekten.com and published there.
*   When you click "Test connection" in the settings, your API key is sent to nekorekten.com to read your plan's usage.
*   When you attach photos to a report, they are uploaded to nekorekten.com. When you edit or delete a report from the "nekorekten.com" page, the change is sent to nekorekten.com.
*   Photos attached to reports are shown as thumbnails on the order screen. Your browser loads them directly from api.nekorekten.com (only in the admin, only for users who can edit orders).

nekorekten.com [terms](https://nekorekten.com/bg/terms) and [privacy policy](https://nekorekten.com/bg/privacy). The nekorekten.com API terms ask you to mention the platform in your own privacy policy.

Notes:

*   Integrate nekorekten.com for WooCommerce requires the Woocommerce plugin to be activated in order to function properly. If you do not have Woocommerce installed, you will need to install and activate it before using Integrate nekorekten.com for WooCommerce.
*   If you have old orders and you do not see an icon indicating that there were negative reviews - you will need to open the order to update it.
*   Your nekorekten.com API key only works from the IP addresses you allow for it. The settings page shows this server's address and a "Test connection" button.

== Installation ==

To install this plugin:

1. Install the plugin through the WordPress admin interface, or upload the plugin folder to /wp-content/plugins/ using ftp.
2. Activate the plugin through the 'Plugins' screen in WordPress. On a Multisite you can either network activate it or let users activate it individually.
3. Go to WordPress Admin > WooCommerce > Settings > Integrate nekorekten.com
4. Create an API key at nekorekten.com, allow your server's IP address for it, paste it in the settings and click "Test connection".

== Frequently Asked Questions ==

= What is Integrate nekorekten.com for WooCommerce ? =
Integrate nekorekten.com for WooCommerce is a powerful plugin designed to enhance the security and trustworthiness of your online business. It seamlessly integrates with nekorekten.com to allow businesses to check their customers reputation and identify any negative reviews associated with them.
= How does the plugin verify customer reputation ? =
The plugin performs comprehensive checks on each customer's history, instantly identifying any negative reviews within the nekorekten.com system. This feature provides valuable insights to help businesses make informed decisions.
= Can I report incorrect customers through the plugin ? =
Yes, Integrate nekorekten.com for WooCommerce encourages active participation in maintaining a safer online community. It allows users to report potentially incorrect customers directly through the platform.
= Will I receive notifications about new orders with negative reviews ? =
Absolutely! The plugin offers real-time email notifications, promptly updating merchants about new orders with negative reviews. This feature allows for proactive responses and ensures high customer satisfaction.
= Is Integrate nekorekten.com for WooCommerce beneficial for my business ? =
Definitely!
= Does Integrate nekorekten.com for WooCommerce support WooCommerce HPOS ? =
Yes, Integrate nekorekten.com for WooCommerce fully supports WooCommerce High-Performance Order Storage (HPOS), with or without compatibility mode. The plugin has been optimized to work seamlessly with the new HPOS system.
= Does it work with the Cart and Checkout blocks ? =
Yes. Orders from the block checkout and the classic checkout are checked the same way, in the background after the order is placed.
= Why do I see "request limit was reached" ? =
nekorekten.com limits how many requests an API key can send per minute and how many searches per day, depending on your plan. Each new order uses up to 2 searches (email and phone). The plugin caches results for one hour, and "Test connection" in the settings shows your plan and how many searches you have left.
= Can I edit or delete a report I sent ? =
Yes, for reports sent from the plugin since version 2.0: go to WooCommerce > nekorekten.com, or use the links in the order's nekorekten.com box. Reports sent earlier or directly on nekorekten.com can be managed on nekorekten.com.
= Where do I find text for my privacy policy ? =
Go to Settings > Privacy > Policy Guide. The plugin suggests a text that mentions nekorekten.com, as the nekorekten.com API terms require.

== Screenshots ==

1. The nekorekten.com box on the order screen: the reports found by email and phone, their photos, and the reports you sent from this shop.
2. Report a customer: quick reasons fill in the order number, date and total; attach photos with drag and drop.
3. WooCommerce > nekorekten.com: totals and the orders whose customer has reports.
4. The reports sent from your shop, with edit and delete.
5. The orders list: a status column and a filter by nekorekten.com status.
6. Settings: API key with a connection test, orders list, email and "Hold risky orders".
7. The "New order" email to the shop shows the reports, only when some are found.

== Changelog ==

= 2.0 =
* **Security:** The report and refresh requests now check that the user can edit orders, not only the nonce
* **Security:** Errors from nekorekten.com are no longer passed to the browser as raw HTTP responses
* **Security:** Links from reports open with rel="noopener noreferrer"; all report fields are escaped as text
* **Added:** "Test connection" button in the settings, with your plan and usage
* **Added:** "Check again" button on the order screen
* **Added:** Hold risky orders: put orders from customers with reports "On hold" automatically (all orders or cash on delivery only)
* **Added:** Photos in reports (JPG, PNG, WebP), with drag and drop
* **Added:** Photos of the reports found on nekorekten.com are shown as thumbnails on the order screen, with a larger view on click
* **Added:** Quick reasons in the report form ("Refused the parcel", "Did not collect"...) that fill in the order number, date and total
* **Added:** WooCommerce > nekorekten.com overview page: totals, the orders whose customer has reports, and the reports sent from your shop (edit or delete them)
* **Added:** Filter the orders list by nekorekten.com status (with reports, without reports, not checked)
* **Added:** Suggested privacy policy text (Settings > Privacy)
* **Added:** An order note when a customer is reported
* **Added:** Declared compatibility with WooCommerce HPOS and the Cart & Checkout blocks
* **Added:** Full Bulgarian translation shipped with the plugin, so every new text is in Bulgarian from day one
* **Improved:** New design of the order meta box, report dialog and settings page (accessible dialog, keyboard support, loading states, clear errors)
* **Improved:** Searches are cached for one hour, so opening an order does not use up the plan's search limit
* **Improved:** New orders are checked in the background, so checkout is not slowed down
* **Improved:** The phone field in the report form is pre-filled and checked with the country picker
* **Improved:** The "New order" email shows the reports only when some are found, and supports plain text emails
* **Fixed:** Phone numbers and emails with "+" were not searched correctly
* **Fixed:** An unusual phone number hid all results on the order screen
* **Fixed:** PHP notices on the order screen with HPOS and when reports have missing fields
* **Fixed:** The "See more" link in the email now opens the order with HPOS too
* **Fixed:** Scripts and styles loaded on every post edit screen; now only on the plugin's own screens
* **Removed:** Font Awesome (Dashicons are used instead) and the REST Countries API request
* Tested with WordPress 7.2 and WooCommerce 11.3
**Release date: December 17, 2026**

= 1.8 =
* **Fixed:** Back to the top of the page in admin
* Tested with WordPress 6.7.1
**Release date: January 06, 2025**

= 1.7 =
* **Added:** New donate link
* Tested with WordPress 6.7
**Release date: November 19, 2024**

= 1.6 =
* **Fix:** Fatal Error with admin notices
* Tested with WordPress 6.6.1
**Release date: July 26, 2024**

= 1.5 =
* **Added:** Full support HPOS
**Release date: July 4, 2024**

= 1.4 =
* **Added:** Required plugins the new option of WordPress 6.5
* Tested with WordPress 6.5
**Release date: April 3, 2024**

= 1.3 =
* Changed version SweetAlert2 to v11.4.8

= 1.2 =
* Changed version SweetAlert to v11.7.10

= 1.1 =
* Added function to show server ip with direct copy option to use for API key configuration in nekorekten.com
* Fix of errors when retrieving data of signals in the order

= 1.0 =
* First release of the plugin.

== Upgrade Notice ==

= 2.0 =
* Security hardening, a new design for the order screen and settings, and fewer requests to nekorekten.com.

= 1.5 =
* **Added:** Full support HPOS

= 1.1 =
* Added function to show server ip with direct copy option to use for API key configuration in nekorekten.com
* Fix of errors when retrieving data of signals in the order

= 1.0 =
* First release of the plugin.

