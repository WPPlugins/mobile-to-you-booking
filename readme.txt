=== Mobile to You – Booking for Businesses That Come to You ===
Contributors: outlawgt
Tags: booking, appointments, scheduling, mobile business, service area
Requires at least: 6.5
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.4
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Booking for businesses that travel to customers. Customers enter their address first and only see times you can actually drive to.

== Description ==

Most booking plugins only check the clock. If you drive to your customers, that means a 9:00 visit in one town and a 10:00 visit across the valley, with no way to make it in time.

Mobile to You checks the drive. Customers enter their address or ZIP code first, and the calendar only offers times that leave enough room to get there from your previous visit and on to your next one.

It is built for one person on the road: mobile groomers, detailers and car washes, hairstylists, barbers, makeup artists, nail techs and massage therapists, tutors, music teachers and in-home trainers.

= How booking works =

1. The customer enters their address or ZIP code. If it's outside your service area, they're told politely before seeing any times.
2. They pick a service.
3. They see only times that fit your route. The "Best fit" time is highlighted: the one that adds the least driving to your day.
4. They enter their name, phone and email, and confirm.
5. You and the customer both get an email with a calendar file. The customer's email has a private link to change or cancel.

= Features =

* Home base, working days and hours, services with length and displayed price
* Service area by radius around home base, a ZIP code list, and area days (for example, Tuesdays in Gilbert), in any combination
* Drive-time-safe time slots with a "Best fit" highlight
* Drive time and wrap-up time handled separately, with no gap when the next visit is at the same address
* Shop visits and house calls in one calendar, with house calls limited to your service area
* Customers can change or cancel from their confirmation email, up to your minimum notice
* Today's route: your day in driving order with drive times between stops, plus an optional map
* Bookings list with reschedule and cancel
* Customer list with saved addresses
* Booking block and [mobile_to_you] shortcode
* Works without any API key. Drive times are estimated from bundled US ZIP code data.
* Optional: add your own Google key for exact drive times with traffic, address autocomplete on the booking form, and Google maps in your route view

Mobile to You does not take payments. Prices you enter are shown to customers as text. It currently supports US addresses.

All bookings and customer details are stored in your own WordPress database.

== Installation ==

1. Install and activate Mobile to You.
2. Go to Mobile to You > Settings. On the Setup tab, enter your home base ZIP code, working hours, average driving speed and wrap-up time.
3. On the Services tab, add at least one service.
4. On the Service area tab, set your radius, ZIP codes or area days.
5. Add the "Mobile to You Booking" block to a page, or use the shortcode [mobile_to_you].
6. Optional: on the Google Maps tab, add your own Google key for exact drive times.

== Frequently Asked Questions ==

= Do I need a Google API key? =

No. Out of the box, drive times are estimated from the straight-line distance between ZIP codes, multiplied by a road factor (1.3 by default) and divided by your average driving speed. Estimates are rounded up to the next 5 minutes. A Google key is optional and gives you exact drive times with traffic.

= How do I get and restrict a Google Maps API key? =

1. Go to console.cloud.google.com and sign in with your Google account.
2. Create a project. Google asks you to add a billing account before Maps can be used. Google includes a free monthly allowance for each API; check Google Maps Platform pricing for the current amounts.
3. Open APIs & Services > Library and enable these three: Maps JavaScript API, Places API (New), and Routes API.
4. Open APIs & Services > Credentials and click Create credentials > API key. This is your browser key.
5. Edit the browser key. Under Application restrictions choose Websites and add your site, for example https://example.com/* and https://www.example.com/*. Under API restrictions choose Restrict key and tick Maps JavaScript API and Places API (New). Save it, then paste it into "Google Maps API key" in Mobile to You > Settings > Google Maps.
6. Create a second API key for drive times. Under Application restrictions choose IP addresses if your host gives you a fixed server IP, otherwise leave it at None. Under API restrictions choose Restrict key and tick only Routes API. Save it, then paste it into "Server key for drive times".
7. Optional but recommended: in Billing > Budgets & alerts, set a monthly budget with email alerts. You can also lower each API's daily quota.
8. Save, then use "Test drive times" on the same screen to confirm it works.

Why two keys? A key restricted to your website only works in visitors' browsers. Drive times are requested by your server, so they need a key restricted by API instead.

= How do radius, ZIP list and area days work together? =

A customer is inside your area if a radius or the ZIP list covers them. Area days add places you only visit on certain days. On a weekday that has area days, house calls that day are only offered inside that day's areas. If all three are off, house calls are offered anywhere.

= What is wrap-up time? =

Time to pack up after a visit before driving to the next one. It's added on top of the drive, and skipped when the next visit is at the same address.

= What does "Best fit" mean? =

Among the times that work, it's the one that adds the least driving to your day and leaves the smallest idle gap. It only shows when other visits are already booked that day.

= Can customers change or cancel? =

Yes. The confirmation email has a private link. Customers can pick a new drive-time-safe time or cancel, up to your minimum notice before the visit.

= Can I have more than one person on the road? =

This version is built for one person on the road. All bookings share one calendar.

= Does it take payments or deposits? =

No. Prices are shown to customers as text, and nothing is charged.

= Can I change the colors? =

Yes. The booking form uses CSS variables on the .mtyou class, such as --mtyou-accent, which your theme can override.

== Screenshots ==

1. Customers enter their address first, pick a service, and only see times you can actually drive to. "Best fit" marks the time that fits your route best.
2. Today's route: your day in driving order, with drive times between stops and a timeline of visits, driving and wrap-up time.
3. The booking form on a phone.
4. Customers outside your service area are told before they see any times, and can book at your shop instead if you offer shop visits.
5. Bookings list. Rescheduling only offers times that fit your route, and customers get an email when you change or cancel.
6. Service area: a radius, a ZIP code list and area days like "Thursdays in Glendale", in any combination.
7. Services with their length, the price customers see, and where each one happens.
8. Setup: home base, shop visits and working hours.
9. Customers and their saved addresses.
10. Booking confirmation. Customers also get an email with a calendar file and a link to change or cancel.

== External services ==

This plugin connects to the services below only after you turn them on. Out of the box it makes no outside connections.

= OpenStreetMap map tiles (optional, off by default) =

Used only if you turn on the route map, either with the "Turn on the map" button on the "Today's route" admin screen or under Mobile to You > Settings > Setup > Route map. Once on, and when no Google key is set, your browser loads map images from tile.openstreetmap.org each time you open "Today's route". The tile server receives your IP address, your browser details and the area of the map you are viewing, as with any web request. No booking or customer details are sent. This happens only in the WordPress admin, never on your public site, and you can turn the map off again at any time.

* Tile usage policy: https://operations.osmfoundation.org/policies/tiles/
* Privacy policy: https://osmfoundation.org/wiki/Privacy_Policy

= Google Maps Platform (optional) =

Used only if you add your own Google key in Mobile to You > Settings > Google Maps.

* Maps JavaScript API and Places API (New): loaded on pages with the booking form, and on the "Today's route" and Settings admin screens. When a customer types an address in the booking form, what they type is sent to Google to suggest addresses, and the chosen address's details are returned. The map on "Today's route" is drawn by Google, with your visits' locations.
* Routes API: when a customer looks for times, and when you open "Today's route", your site sends the map coordinates of your home base, your shop if you have one, and the day's visit locations to Google to get drive times with traffic. No names, emails or phone numbers are sent.

You pay Google directly for your usage under your own Google account.

* Google Maps Platform Terms of Service: https://cloud.google.com/maps-platform/terms
* Google Privacy Policy: https://policies.google.com/privacy

= Google Maps directions links =

On "Today's route", each address links to Google Maps directions. Nothing is sent unless you click a link, which opens Google Maps in a new tab.

== Credits ==

* US ZIP code locations come from the US Census Bureau's ZIP Code Tabulation Areas (public domain), prepared by the us-zips project (MIT License).
* Leaflet 1.9.4 (BSD 2-Clause License) draws the admin route map when no Google key is set.

== Changelog ==

= 1.0.4 =
* Initial release.
