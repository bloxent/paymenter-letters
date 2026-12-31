# Letters for Paymenter

News by e-mail, reminders, and letters that go out by themselves. By Bloxent, part of Zrzur.

<!-- cover -->
![Letters for Paymenter: written once, sent at the right time](art/cover.png)
<!-- /cover -->

- **Build a letter of parts:** text, button, picture, products with their prices, what is in the cart, a coupon of one's own. Look at it, send it to yourself, then to everybody.
- **Who gets it:** who asked for letters, or customers who have not said no. All of them, with a running service, of certain products, who left, who never bought.
- **By themselves:** something was left in the cart, the first bill was paid, an account without an order, the last service ended, a bill is due soon, a bill is late. As many as you like for each, hours or weeks later. Six ready ones to begin with, in seven languages.
- **One coupon for each person,** good once, made when the letter goes out.
- **One look for everything your shop sends,** also the letters of Paymenter itself: your colours, readable in each of them. Nothing you have saved is changed.
- **Subscribing** at the foot of the shop or in the account. The address counts only after its owner has pressed the button in the first letter.
- **Leaving** with one press, in the letter and in the mail program itself.

<!-- pictures -->
## In pictures

### Letters that go out by themselves

After the first bill, when something was left in the cart, when a bill is late. Each is off until you turn it on.

![Letters that go out by themselves](art/page.webp)

### News for your customers

Write once, look at it, send it to yourself first.

![The list of letters](art/news.webp)

### Write by looking

Text, pictures and buttons in blocks, in the colours of your shop.

![The form for a new letter](art/write.webp)

<!-- /pictures -->

## Put it in

<!-- way -->
The short way is one press on our page [Bloxent](https://github.com/bloxent/paymenter-bloxent), or `blx shop install letters` on the command line. By hand:
<!-- /way -->

1. Upload the file under *Extensions*, or unpack it into `extensions/Others/BloxentLetters`.
2. Turn on **Letters**, enter who writes and how many letters a minute your mail provider takes.
3. In the admin area under *Letters → By themselves*, press *Put in ready letters*, read them, turn on what you want.

Tried with Paymenter 1.6.3. Its cron job and its queue have to run, as for Paymenter itself.

## Good to know

- Nobody gets the same letter twice. If a letter fails, it is shown as failed and not sent again by itself.
- A letter you turn on looks forward only. Nobody is written to about last year.
- Two letters that advertise and go out by themselves have some days between them. Bills do not count.
- It counts how often links are pressed, not by whom. There is no hidden picture that reports who opened a letter.
- Whom a letter went to is forgotten after 90 days. Who said no is remembered, or they would get letters again.
- What you may send without being asked differs by country. Ask somebody who knows the law where you are.
- We have not tried it with every mail program. Very old ones show the letter without colours.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
