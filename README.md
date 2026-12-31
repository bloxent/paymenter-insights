# Insights for Paymenter

The numbers a shop is run by, on one page. Part of Bloxent, by Zrzur.

<!-- cover -->
![Insights for Paymenter: what came in, and who is about to leave](art/cover.png)
<!-- /cover -->

## What it shows

- **Came in**: payments less refunds, by day, week or month, against the time before. Half a day is compared with half a day, not with a whole one.
- **Every month**: what running services bring in, whatever their period, and what is already cancelled.
- **Next 30 days**: the renewals to come, if nobody leaves.
- **Not paid yet**, and how much of it is late.
- **Best products** and **how people pay**, with the fees.
- **Worth a friendly word**: customers with running services who show a sign of leaving. They cancelled one, a bill is late, a payment failed, or their question waits too long. The signs are facts you can look at, there is no secret score.
- **Who came, who left**, and what they said when they left.
- **A letter every Monday** with the week in ten lines, to whom you like.

Each currency stands for itself; two are never added up. The course can be downloaded as a list.

<!-- pictures -->
## In pictures

### What came in

By day, week or month, beside what comes every month and what is not paid yet.

![Numbers and the chart of income](art/page.webp)

### What sells and how people pay

The best products, the ways to pay, and who is about to leave.

![The best products and ways to pay](art/more.webp)

<!-- /pictures -->

## Install

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install insights` on the command line. By hand:
<!-- /way -->

Put the folder `BloxentInsights` into `extensions/Others/` of Paymenter 1.6 or later, then turn it on under *Administration, Extensions*. Staff need the right *See the numbers of the shop*. The letter and the daily line need the cron job of Paymenter.

## Good to know

- Paying with credit is not income a second time: the money came when the credit was bought.
- A refund counts on the day of its payment, because Paymenter keeps no day for refunds.
- Paymenter keeps no history of its services. Insights writes one line each evening from the day you turn it on, without names, so the course of the monthly sum begins there.
- Nothing leaves your shop. This is not bookkeeping; see Invoices for lists for your bookkeeper.

Tried with Paymenter 1.6.3 and made-up customers and bills, counted against the database. Not tried: a shop with years of real sales.

## Tests

`tests/run.sh <container>` runs in a local Paymenter; everything is rolled back at the end.
