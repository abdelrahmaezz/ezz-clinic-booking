# Ezz Clinic Booking

A simple appointment form for clinic websites on WordPress.

![Ezz Clinic Booking](screenshots/booking.png)

## Features

- Visitors choose a service, a date, and one of the free times
- A booked time cannot be booked twice, even when two people send at the same moment
- Working days, hours, appointment length, and holidays are set in the dashboard
- Requests are listed in the dashboard with a status: new, confirmed, completed, or cancelled
- Cancelling a booking opens its time again
- Optional email for each new request, without patient details
- Arabic translation and right-to-left support

## How to use

1. Install and activate the plugin.
2. Check the time zone under **Settings > General**.
3. Set the services and hours under **Bookings > Settings**.
4. Put `[ezz_booking]` in any page.

## Privacy and security

- Only administrators can see bookings. Give another role the `manage_ezz_bookings` capability to let it in.
- Bookings are left out of the public REST API, search, and exports.
- Old bookings can be deleted automatically after a number of days. This is off by default.
- Deleting the plugin removes its settings and keeps the bookings.
- The form has a hidden trap field for bots and allows 5 bookings an hour from one address.

If your server sees all visitors under one proxy address, raise the limit or turn it off:

```php
add_filter( 'ezzbk_hourly_limit', '__return_zero' );
```

## For developers

`ezzbk_created` runs after a booking is saved, and `ezzbk_available_times` filters the times offered on a date.

## Limits

One appointment at a time, so it suits a single doctor or room. It does not take payments or send messages to patients.

## Requirements

WordPress 6.4 or later and PHP 7.4 or later.

## License

[GPL-2.0-or-later](LICENSE)

Made by [Abdelrahman Ezz](https://abdelrahman-ezz.com/).
