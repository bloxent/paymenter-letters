# Letters for Paymenter

News by e-mail, reminders, and letters that go out by themselves. By Bloxent, part of Zrzur.

<!-- cover -->
![Letters for Paymenter: written once, sent at the right time](art/cover.png)
<!-- /cover -->

- **Build a letter of parts:** text, button, picture, products with their prices, what is in the cart, a coupon of one's own. Look at it, send it to yourself, then to everybody.
- **Who gets it:** who asked for letters, or customers who have not said no. All of them, with a running service, of certain products, who left, who never bought.
- **By themselves:** something was left in the cart, the first bill was paid, an account without an order, the last service ended, a bill is due soon, a bill is late. As many as you like for each, hours or weeks later. Six ready ones to begin with, in seven languages.
- **The letters of the shop itself, built of parts.** A new bill, a server that is ready, a new password: text, buttons, pictures, what was bought, products with today's prices. No code. Letters of other extensions too. Every one can go back to what it said before.
- **All twelve letters of Paymenter, ready in seven languages.** One press, and your customers read them in Arabic, Chinese, English, French, German, Russian or Spanish, with days written the way people there write them.
- **On the phone too.** What stands under the bell also goes to Telegram, and by SMS when it is urgent. Each customer turns it on and proves the number first. Twilio, seven.io, Vonage, or an address of your own.
- **One coupon for each person,** good once, made when the letter goes out.
- **One look for everything your shop sends,** also the letters of Paymenter itself: your colours, readable in each of them. Nothing you have saved is changed.
- **Subscribing** at the foot of the shop or in the account. The address counts only after its owner has pressed the button in the first letter.
- **Leaving** with one press, in the letter and in the mail program itself.

<!-- pictures -->
## In pictures

### The letters of the shop, built of parts

A new bill, a server that is ready, a new password. Words in curly brackets are filled in by the shop.

![The form for the letter about a new bill](art/own.webp)

### On the phone too

Customers turn on Telegram or SMS for themselves, and prove the number first.

![The page for news, with Telegram and text messages](art/phone.webp)

### What went to phones

And what did not get there, with the reason.

![The list of messages to phones](art/texts.webp)

### Letters that go out by themselves

After the first bill, when something was left in the cart, when a bill is late. Each is off until you turn it on.

![Letters that go out by themselves](art/page.webp)

### News for your customers

Write once, look at it, send it to yourself first.

![The list of letters](art/news.webp)

### Write by looking

Text, pictures and buttons in blocks, in the colours of your shop.

![The form for a new letter](art/write.webp)

### In Arabic and on a phone

<img src="art/arabic.webp" width="66%" alt="The same page in Arabic, from right to left"> <img src="art/phone.webp" width="26%" alt="The same page on a phone">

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
- What you type into a letter is never run as a template. A letter for a new password cannot be kept without the button that leads there.
- Paymenter does not write down which language a customer reads, so the letters of the shop go out in one language.
- SMS has walls around it, because strangers could make you pay: only after a paid bill, only to countries you name, three codes a day for one number, and a limit for each person.
- Telegram is asked once a minute, so it also works for a shop that cannot be reached from outside. Write */stop* to the bot and it is quiet. Use a bot that does nothing else.
- We tried SMS and Telegram against a stand-in that answers as their papers say, not with a real account.
- It counts how often links are pressed, not by whom. There is no hidden picture that reports who opened a letter.
- Whom a letter went to is forgotten after 90 days. Who said no is remembered, or they would get letters again.
- What you may send without being asked differs by country. Ask somebody who knows the law where you are.
- We have not tried it with every mail program. Very old ones show the letter without colours.

## Test it

`tests/run.sh <container>` runs all checks in a local Paymenter and undoes everything. Never on a shop with customers.
