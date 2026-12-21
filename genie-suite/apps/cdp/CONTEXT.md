# Customer Data Platform

The separately sold product for POS Tenants: Members, Consent, Segments, Campaigns, Automations, Vouchers and loyalty. Staff sign in through Genie's Keycloak; the terms the whole suite shares (Tenant, Outlet, Staff, Back Office, Plan, Entitlement, Role, Permission) are in the [root glossary](../../CONTEXT.md).

## Language

**Customer Data Platform**:
The separately sold product for POS Tenants that holds Members and runs Campaigns, Automations, Vouchers and loyalty. Abbreviated CDP.
_Avoid_: CRM, marketing module, Customers page

**Customer API**:
The part of the CDP that holds each Customer's data and serves POS, the Mini Program Backend and the Mobile App Backend: Members, consent, POS Orders (Guest orders included), Visits, points, Wallets, and what is held on an order. It takes no orders: it records each one once it is completed (ADR-029). It has its own database (`genie_cdp_customer`) and code (`app/Customer/`); the rest of the CDP reads it only through its classes (ADR-025).
_Avoid_: Operational Data, Customer Data, Customer Core

**POS**:
Genie's in-house POS: its terminals and its backend service, the system of record for its own orders and the Menu. The CDP is sold only to its Tenants. Other POS systems are named by their own names (EIOS, HH, MP API).
_Avoid_: Genie POS, till, main backend

**Mini Program**:
A Tenant's web-based (H5) ordering app, which the customer opens in their phone's browser, for example by scanning a QR code at the table or counter, as with Chagee's H5 ordering. It runs on no platform (not WeChat, Alipay or TNG), so the customer has no platform login. Its orders belong to the Mini Program Backend.
_Avoid_: WeChat mini program, app (the mobile app is a separate channel)

**Mini Program Backend**:
The mini program's own service, and the system of record for mini program orders: its menu, Dine-in Sessions, Pickups, bills and payments. One of the consumer API's two clients: it signs customers in (and so up), keeps their Member Token as its session, holds their points, and reports each order once it is completed (ADR-029, ADR-030).
_Avoid_: backoffice backend, mini program (when you mean its backend)

**Mobile App Backend**:
The mobile app's own service, and the consumer API's other client. It signs customers in as the Mini Program Backend does, and is the only one that uses Vouchers. It does not report orders: for now the app's orders reach POS through the Mini Program Backend, and POS reports them.
_Avoid_: app (when you mean its backend), mini program

**Member** (CDP):
A diner registered with a Tenant's CDP, identified by Tenant + normalised phone. The phone is unique among the Tenant's Members who are not anonymised, and staff can correct it. The CDP is its system of record; the warehouse resolves it into `dim_members` like any Member-shaped Source.
_Avoid_: contact, user, customer (Customer = Member + Guest)

**Anonymised Member**:
A Member whom staff anonymised at the customer's request under the PDPA (ADR-043; Delete Member before HITL 10b). Their personal data (name, phone, email, birthday, gender, Delivery Addresses) leaves the Member and is kept, shown nowhere, in an archive: hidden, not erased. They stay as an unnamed Member ID with their orders and points, so figures do not change, and the warehouse keeps counting them. Their Consent is withdrawn, they leave every Segment, Campaign and lookup, and their phone is free to sign up again as a new Member who starts afresh. All Members lists them only on its Closed tab; their profile shows their orders only. An order reported after it is kept as theirs, and earns nothing. It cannot be undone in the CDP.
_Avoid_: deleted, erased, closed (the tab, not the Member), inactive

**Delivery Address**:
An address in Malaysia a Member keeps in the mobile app (HITL 11), labelled home, work or other: up to 10, one of them their primary, whose city and state are the Member's City and State on the profile and in All Members. Personal data: the Member adds, changes and removes them through the Customer API; staff see them and cannot change them; they are never loaded into the warehouse. The mini program's orders keep their own addresses (ADR-029).
_Avoid_: delivery (a Broadcast's message to one Member), location, outlet

**Join Source**:
How a Member came to the CDP, and at which outlet. Either *pos*: signed up at a POS terminal, or captured offline on an order; or *mini_program*: signed up in the mini program. The mobile app adds its own later.
_Avoid_: channel (a Consent term), origin, signup type

**POS Event**:
One event POS or the Mini Program Backend delivers about an order (`OrderCompleted`, `OrderVoided`, `OrderRefunded`), identified by its `event_id`. Each reports only its own orders. The CDP stores each once in its inbox, ignores repeats, and processes it in the background; a failed one can be retried. A completion or void whose order already has its `order_version` or a newer one changes nothing and is *superseded*, with the version that superseded it. Kept for good, as delivered, as the permanent record of every order (ADR-036): nothing deletes it. Once processed, an offline capture's personal fields (`phone`, `first_name`, `email`) are stripped and replaced by the `member_id` it reached; a failed event keeps them until it is retried.
_Avoid_: webhook, message, order event (when you mean the POS Order)

**POS Order**:
The CDP's record of one completed order, from the POS or the mini program (its `channel`): its IDs, outlet, dates, order type, its totals (gross, discounts, service charge, tax, collected, refunded), whether it was captured offline or voided, and its Member when it has one, with the points it earned and spent, the Member's tier at the order and when its points expire. Every order is recorded, Guest orders included. It holds its *Order Lines*, *Order Payments* and *Order Refunds*, and no personal data. Staff see it on *All Orders* (its route and code say `transactions`, ADR-036). POS owns its own orders and the Mini Program Backend the mini program's; the CDP records each once it is completed.
_Avoid_: transaction, sale, receipt

**Order Line**:
One line of a *POS Order*, as its producer sent it: item, category and combo IDs, qty, unit price, promotion and Voucher discounts, and net. A newer `order_version` replaces the order's lines; the earlier ones stay in its *POS Event*.
_Avoid_: item (when you mean the line), basket line

**Order Payment**:
One payment on a *POS Order*, as its producer sent it on the order's latest completion: its method (cash, e-wallet, card, cash voucher, DuitNow, loyalty or other), its provider when it has one (TNG eWallet, VISA, Maybank), and its amount. Recorded as sent: the CDP does not check that an order's payments add up to what it collected, and a loyalty payment spends no points. A cash voucher payment is a *Cash Voucher*, and names the *Reservation* that held it; there is no paper or gift voucher method yet (one is `other`). A newer `order_version` replaces them; the earlier ones stay in its *POS Event*.
_Avoid_: tender

**Order Refund**:
One `OrderRefunded` on a *POS Order*: its total, when it happened, the amount that counted (capped at what was left to refund), and its lines. The order's `refunded` is their sum.
_Avoid_: return, reversal

**Orders**:
How many *POS Orders* there were, voided ones left out. An order refunded in part or in full still counts. One of the two metrics the CDP reports on its orders (All Orders), with *Gross Sales*; an average order is *Gross Sales* ÷ *Orders* (ADR-039).
_Avoid_: transactions (when you mean the count), Visits (a Visit needs a Member)

**Net Orders**:
How many *POS Orders* there were, voided ones included: every order the POS sent (the user, 2026-11-04).
_Avoid_: Orders (which leaves voided ones out)

**Gross Sales**:
What the *POS Orders* sold, at their items' prices: before promotion and Voucher discounts, service charge and tax. An order refunded in part or in full counts in full; a voided order counts nothing. One of the two metrics the CDP reports on its orders, with *Orders* (ADR-039).
_Avoid_: revenue (ambiguous), sales (say which), collected (after discounts, with service charge and tax)

**Net Sales**:
*Gross Sales* less promotion and Voucher discounts and less refunds, never below nothing for any one order; a voided order counts nothing. *Attributed Sales* is the Net Sales of the orders credited to a Campaign.
_Avoid_: net total (an order's own figure, what it collected less refunds)

**Total Spent**:
What a Member paid across their *Visits*: what each collected less what was refunded, on the order's own day. All Members, a Member's profile, a Segment's spend and the Lifecycle page's spend count it, as the loyalty tiers do; a Member's average spend is it ÷ their Visits, a refunded Visit included (the user, 2026-11-04).
_Avoid_: Gross Sales (a Member's figure is what they paid), lifetime value

**Visit**:
A POS Order that has a Member and was not voided: the customer came in and had a meal. A voided order is not a Visit; it is kept, and listed in the Member's PDPA export. Each order is one Visit, even when the same Member orders twice at one outlet on one day: one person usually pays for the whole table, so a sitting cannot be told apart reliably. A refunded order is still a Visit. What the Member spent on it adds to their *Total Spent*.
_Avoid_: check-in, transaction

**Guest**:
A POS Order with no Member (a *Guest order*), or the customer who placed it: they gave no phone, or one that is not a Malaysian mobile. The prototype's word, on screen and here (HITL 1); the code's filters and counts still say `walk_in`.
_Avoid_: walk-in, anonymous customer

**Consent**:
A Member's recorded permission to receive marketing on one channel (SMS, email, WhatsApp, push). Kept as an append-only history; the latest row per channel is the Member's Consent, and with no row there is none. Push is asked only by the mobile app, at sign-up or in the Account: POS and the mini program never record it (slice 9c). Every other channel defaults to yes at sign-up, under a privacy notice saying the phone number is used for marketing and the Member can opt out later; the customer can untick a channel, or not give a phone at all. Each row has a source: *pos* (recorded at a POS at sign-up, with the outlet and the staff ID); *mini_program* and *app* (recorded by the customer in the mini program or the mobile app: at sign-up, with the outlet, or later in their Account); *opt_out_page* (the Member opened the opt-out page, an Opt-out, which withdraws every channel); *opt_in_page* (the Member pressed *Opt in again* on that page, which grants back exactly what it withdrew; slice 9d); *stop_reply* (the Member replied STOP to a Broadcast SMS; no longer recorded since slice 9b, kept on older rows); *deletion* (withdrawn because staff anonymised the Member; named for Delete Member, which Anonymise replaced); *staff_request* (Do Not Direct Market: staff withdrew every channel at the Member's request, recorded with the staff user and how the request came in, by the outlet or HQ; HITL 10a). Staff cannot otherwise change a Member's Consent after sign-up, nor grant it back after Do Not Direct Market: the Member changes it themselves, in the mini program or the app.
_Avoid_: subscription, opt-in flag

**Segment**:
A saved, versioned rule set over Member facts that selects Members. Every line must match, and a line can be a group where one condition is enough. Rules run against the warehouse's facts as of the last nightly refresh. A Segment is archived, never deleted.
_Avoid_: list, audience (when you mean the rule), Customer segment (HH catalog), RFM segment (an analytics label)

**Segment Version**:
One saved set of a Segment's rules. Each save that changes the rules creates the next version; a version never changes, so a Campaign that names one always means the same rules. Renaming creates no version.
_Avoid_: revision, draft

**Segment Fact**:
One thing a Segment's rules can test about a Member, as of the last Closed Day, such as their Visits in the last 28 days, their Tier, or whether their profile is complete (slice 13g). Its key is stored in Segment Versions, so it is never renamed.
_Avoid_: attribute, field, property

**Prebuilt Segment**:
A Segment that Genie defines and ships to every CDP Tenant, such as *Weekly Regulars*, *Lapsing* or *Incomplete Profile*. Only Genie changes it, as a new Segment Version; staff duplicate it into a Segment of their own to adapt it.
_Avoid_: template, system segment, default segment

**Segment Membership**:
A Member's period in a Segment: the day they entered and the day they left, recorded by the daily run of each Segment. Not the Audience Snapshot, which is what a Campaign actually went to.
_Avoid_: audience

**Usual Gap**:
The median number of days between the days a Member visited. It needs 2 days visited (slice 10, D3); before that it is not known yet.
_Avoid_: frequency, cadence (the Dashboard's Visit Cadence bands)

**Rhythm**:
A Member's Usual Gap in the Prebuilt Segments' bands: *Weekly* (up to 7 days), *Fortnightly* (8–14), *Monthly* (15–30), *Occasional* (over 30) and *Not known yet* (fewer than 2 days visited). A Rhythm on the customer analytics and its Segment are always the same Members.
_Avoid_: frequency band, cadence

**Day Part**:
When in the day a Visit was, by its completion in Malaysian time: *Breakfast* (07:00–11:00), *Lunch* (11:00–15:00), *Tea* (15:00–17:00), *Evening* (17:00–21:00) and *Late night* (21:00–07:00, so a late order counts with the night before it). Fixed, and the same for every Tenant. The names and hours are prototype v1.1's, but for the two spans it leaves in none: 11:00–11:30 is Lunch's and close to 07:00 Late night's. The keys stay `dinner` and `supper`. A Member's *Preferred Day Part* (All Members, the Member page) and *Usual daypart* (a Segment condition, v1.1's spelling) are the one with most of their Visits over 364 days; a Segment's *main Day Part* the one with most of its Members' Visits. Not the Campaign builder's quiet-time dayparts (Breakfast to Late, on the prototype's own hours).
_Avoid_: meal period, shift, Dinner and Supper (as names)

**Lifecycle Stage**:
Where a Member stands against their own Usual Gap: *Never visited*, *Active* (quiet for up to 2× it), *Lapsing* (up to 3×), *At risk* (up to 4×), *Dormant* (more, or 180 days quiet). With one day visited, a fixed 14 days stands in for the Usual Gap. Not the Dashboard's churn bands, which use fixed days for everyone. It has a history (slice 12): between two days visited, a Member's stage follows from the days quiet and the Usual Gap as of the earlier day, from the Tenant's first POS Order on.
_Avoid_: churn status, lapsed (as a stage), Active Member (the Dashboard's KPI)

**Stage Move**:
A Member entering a Lifecycle Stage from another, on the day it happens: joining (into *Never visited*, or *Active* when they join with a Visit), a first Visit, coming back to *Active*, or stepping down. Totals of these are what the Lifecycle page shows; a Visit while *Active* is no move.
_Avoid_: transition, churn event

**Audience Snapshot**:
The fixed set of Members a Campaign's Broadcast went to, captured when it starts sending from its Segment version as of the last Closed Day, and never changed. Members over the Frequency Cap are in it: they got the Voucher, not the message.
_Avoid_: recipient list, segment membership

**Campaign**:
Outreach staff build once and report on as one: a name, a Campaign Goal, a Campaign Type, a Segment (perhaps narrowed by Preferred Outlet), an optional Offer and a message, sent in one or more Broadcasts: its sends, and perhaps a Follow Up. Each send gives the Offer only to Members no earlier send of the Campaign gave it, before its message. The Offer is fixed once a send starts. The only way staff reach a Segment. Has a Campaign State; its results are its Campaign Results.
_Avoid_: Promotion, Order campaign identity (the POS coupon on an order), blast

**Campaign Goal**:
What a Campaign is for, picked first: win back, second visit, regulars, quiet hours, average order, an item, an outlet, festive, sign-ups, announcement, or from scratch. It sets what the builder fills in, and how the Campaign is measured: an announcement gives no Offer and is judged on delivery alone.
_Avoid_: objective, type

**Campaign Type**:
How a Campaign goes out: *send once* (now, or at a time staff pick), *repeating* (weekly or monthly, on the days and at the time staff pick, until a last day at most 92 days on), or *self-promote* (sign-ups only: nothing is sent; staff share the Voucher's code themselves between two dates, and may record what promoting it cost, its Promotion Spend). Campaign Performance's breakdowns group sends as *One-off*, *Scheduled* (a repeating Campaign's) and *Automation*.
_Avoid_: timing (an Automation's), schedule, mode

**Preferred Outlet**:
The outlet a Member orders from most. A Campaign may go only to the Members of its Segment whose Preferred Outlet is one it names; the outlet goal names its own.
_Avoid_: favourite outlet (in prose), home outlet, store

**Campaign State**:
Where a Campaign is: *Draft* (being built, nothing to send), *Scheduled* (a send waiting, nothing sent), *Running* (a send has gone out), *Paused* or *Ended*. Draft, Scheduled and Running follow its Broadcasts; Paused and Ended are staff's, and no send moves a Campaign out of them. A paused Campaign starts no send until resumed, and the messages its sends have not yet sent wait; ending one cancels what is still scheduled and what is still to be sent. A Running Campaign with nothing left to send ends 14 days after its last send, when the orders Ordered After it are in; an announcement as its last send is out, being judged on delivery alone; a self-promote one runs from its first day to its last. *Sending* is a Broadcast's state, not the Campaign's.
_Avoid_: status (in prose), live, active, completed

**Follow Up**:
A Running Campaign's one extra send, to the Members it already messaged who have not ordered since its first send, or who have not used its Voucher. It gives no second Voucher, and names the one already given.
_Avoid_: reminder (one possible text), retarget, second send (a repeating Campaign's next send)

**Make It Automatic**:
A Campaign's next step that turns what it did into an Automation: it opens the lapsed Automation, ready to review, with the Campaign's Offer and message, showing what changes once it is saved. The Campaign itself is left as it is.
_Avoid_: convert, clone (Duplicate makes another Campaign)

**Messaged**:
A Member a send's message went out to, on any channel: a WhatsApp or SMS sent or delivered, a push sent. A Member skipped, capped or failed was not messaged.
_Avoid_: reached, contacted, sent (a Delivery's status)

**Recent Overlap**:
The Members a Campaign with the same Campaign Goal messaged in the last 14 days. A Campaign's send leaves them out unless staff untick it; a send from scratch has no goal to overlap. It never stops a send, unless it leaves nobody.
_Avoid_: duplicate, conflict, fatigue (the Frequency Cap)

**Automation**:
A standing rule that gives an Offer, sends a message, or both, to each Member its trigger names, when its timing falls due. Eight triggers, one Automation each per Tenant: *welcome*, *profile completed*, *after first order*, *birthday*, *points expiring*, *almost at next tier*, *reached new tier* and *lapsed*; a trigger with no Automation is *not set up*. The timing is the trigger's own: right away, some days after, some days before, on the day, the 1st of the birthday month, or within a share of the next tier. It goes out at its Send At, on the first of its channels in the Channel Order that reaches the Member. It is *On* or *Off*, staff's switch: it acts only on what falls due while it is on, skips what fell due more than 2 days ago (stale), no longer holds (changed) or is outside its Preferred Outlets, and reaches a Member only as often as its Once Rule allows. Turning it off cancels the messages it has queued and not yet sent; Vouchers it already gave are kept. Its results are its Campaign Results, by month.
_Avoid_: triggered campaign, journey, flow, auto campaign

**Send At**:
When in the day an Automation's message goes out, in Malaysian time, for a timing counted in days: a half-hour staff pick from 09:00 to 20:30, or the trigger's own time (for a trigger that falls on a date, such as a birthday or a Member becoming Lapsing, when Quiet Hours end). A timing of right away goes out when the trigger happens.
_Avoid_: schedule, send time (a Campaign's)

**Once Rule**:
How often one Automation reaches one Member, fixed by its trigger: welcome, profile completed and after first order once ever; a birthday once a year; points expiring once for each day their points expire; reached new tier once for each tier; lapsed once for each lapse and at most once every 90 days; almost at next tier once for each tier and at most once every 30 days.
_Avoid_: frequency cap (the Tenant's, across all messages), cooldown

**Member Moment**:
One thing that happens to one Member on a business day, which an Automation can act on: *joined*, *first visit*, *profile completed* (their own edit completed it), *birthday* and *points expiring* (written up to 60 days ahead, so an Automation can act days before), *tier up* (with the tier reached) or *lapsed* (entered Lapsing, by the Member's own Usual Gap). Recorded by the Customer API. *Almost at next tier* is a condition read when an Automation runs, not a Moment. The older *birthday month* Moment (ADR-041) is no longer written: a birthday Automation's timing gives the 1st of the month.
_Avoid_: trigger (the Automation's setting), event (a POS Event)

**Messaging Rules**:
A Tenant's Quiet Hours, Frequency Cap and Channel Order, kept by the Customer API at delivery for every marketing message, on every channel.

**Messaging Setup**:
Where staff keep what every Campaign and Automation sends with: the Tenant's WhatsApp Templates, Messaging Rules, message credits and Test Phones.
_Avoid_: messaging settings (one of its tabs), templates page

**Quiet Hours**:
The daily window, in Malaysian time, in which no marketing message is sent, on any channel; one due inside it waits until it ends.

**Frequency Cap**:
The most marketing messages a Member gets from a Tenant in a number of days, every channel counted together (a WhatsApp only once Meta takes it). A Delivery over it is skipped as *capped*. An Automation also has a limit of its own for each Member, its Once Rule.

**Broadcast**:
One send to a set of Members, owned by exactly one Campaign or Automation run: a Campaign's send (Send 1, Send 2 and so on, or its Follow Up). It names one or more Message Channels, and each Member gets at most one message from it, on the first of them, in the Channel Order, that reaches them. A Campaign's has its own Segment version, text (fixed when it is scheduled) and send time, and is scheduled, sending, sent, cancelled or failed; it can be changed or cancelled only while scheduled, and never once it has started. It has no page of its own: its Campaign's page lists it. Without text it only gives out the Campaign's Voucher. A Member none of its channels reaches when their message goes out is skipped.
_Avoid_: blast, notification

**Message Channel**:
How a Broadcast or Automation reaches Members: *WhatsApp*, *SMS* or *push*. A channel reaches a Member who has Consent for it and, for push, an active Push Device that accepts it, or for WhatsApp, a number on WhatsApp; it is decided as their message goes out. Push is offered only to a Tenant with the `mobile_app` entitlement. A Broadcast with only an Offer has none.
_Avoid_: medium, transport

**Channel Order**:
The order in which a Tenant's channels are tried for each Member, a Messaging Rule: *reach* (WhatsApp, SMS, push), every Tenant's until it chooses another, or *cost* (push, WhatsApp, SMS). A Member a channel cannot reach is handed to the next channel the Broadcast names; one over the Frequency Cap is not.
_Avoid_: fallback, priority

**Push**:
A notification on a Member's phone through the mobile app: a title of up to 50 characters and a body of up to 150, in any language, filling in `{brand}` and the Broadcast's blanks, such as `{{first_name}}`, for each Member. In the Campaign builder it follows the WhatsApp or SMS text until staff edit it: the first sentence is the title and the next ones the body, up to 110 characters. Tapping it opens the Voucher it carries, the profile for a Profile Offer, or the app's home. The CDP sends it through FCM or APNs, by the device's token, and it costs nothing. *Sent* means the provider accepted it; there is no *delivered*.
_Avoid_: notification (alone), push message

**Push Device**:
A phone a Member uses the mobile app on, with the token FCM or APNs gave it, registered by the Mobile App Backend at each sign-in, when the token changes, and monthly in the background. Active until it is signed out, its token is rejected by the provider, or it has not been heard from for 60 days (set inactive by a weekly job, not deleted). A phone signing in as another Member moves to them.
_Avoid_: token (the device's credential, not the device), subscription

**SMS**:
A Campaign's or an Automation's text message. English only for now; it may fill in `{brand}` (the Tenant's name) and the blanks the send fills, such as `{{first_name}}` (a Member's value an SMS cannot hold, such as a name in Chinese, gets the fallback). `RM0 {brand}: ` is added before it and each Member's opt-out link after it; the whole may run to 3 SMS parts of 153 characters, each billed. It may hold no link or phone number: Malaysian networks block SMS with either.
_Avoid_: SMS template (retired), text blast

**SMS Without the App**:
The SMS a Broadcast sends the Members it reaches by SMS who have no active Push Device, when it puts a Voucher in Wallets: they have no Wallet to open it in, so the text does not mention the Voucher.
_Avoid_: plain SMS, no-voucher SMS

**WhatsApp Template**:
Staff's WhatsApp message, written once and sent only after Meta approves it: a header (none, a line of text or an image), the text with blanks such as `{{first_name}}` filled in for each Member, an optional footer and up to three buttons, in one language and one category (*Marketing* or *Utility*). It has versions: each is a *draft* until submitted, then *waiting* for Meta's review, then *approved* or *rejected* with Meta's reason, and never changes after it is submitted. A Campaign sends its latest approved version, so one keeps sending while a change to it is in review. Its name and language are fixed once it is first submitted.
_Avoid_: WhatsApp message (for the template), WABA template

**Beely Starter**:
One of Genie's twelve WhatsApp Templates every Tenant is given (`StarterTemplate`): one per Campaign goal and Automation trigger, Reminder for a Follow Up, and *No voucher: come by soon* for a message with no Voucher. A Tenant gets them as drafts at its first sign-in, submitted to Meta by Genie, not by staff, and a deploy submits any Meta could not take then; a goal or trigger picks its starter once approved. They are the Tenant's own after that: staff may change or archive them, and Genie never gives one back.
_Avoid_: system template, default template

**WhatsApp Daily Limit**:
How many Members Meta lets a Tenant's WhatsApp account message in any 24 hours. A send past it waits, queued, until room opens as earlier messages turn a day old, so a large send goes out over days; a Member already messaged in those 24 hours takes no more of it.
_Avoid_: rate limit, quota, Meta's marketing limit (Meta holding back one Member's message, a failure)

**Delivery**:
One Broadcast's message to one Member on one channel (or one test send to a Test Phone), with its status. An SMS Delivery is queued, sending, sent, delivered, failed or skipped (no Consent), with the gateway, parts and rate it went at. A push Delivery reaches every active Push Device of the Member and is queued, sending, sent, failed or skipped (no `mobile_app` entitlement, no Consent, no device); it records whether the SMS was sent in its place. A WhatsApp Delivery is queued (perhaps waiting out the WhatsApp Daily Limit), sending, sent, delivered, failed (held back by Meta's marketing limit, number not on WhatsApp, wrong or inactive number) or skipped (no Consent), costs only once delivered, and records whether it was handed to the next channel. The Customer API keeps them, since it holds the phone numbers and device tokens.
_Avoid_: send (as a noun), message (without qualifier)

**Opt-out**:
A Member withdrawing their Consent themselves: in the mobile app's account, per channel, or on the opt-out page, which withdraws every channel at their Tenant and tells them so. Two ways reach the page: the link at the end of every marketing SMS, `Opt out: {base}/o/{code}`, with the Member's own Opt-out Code (slice 9d, ADR-037); and the mini program, which opens it in a new tab for a signed-in Member, posting their Member Token (slice 9b, ADR-033). Opening the link only asks: the Member opts out by pressing *Opt out*, so a link preview or virus scanner, which opens links but presses no buttons, opts no one out. The page then offers *Opt in again*, which turns back on exactly the channels it turned off. STOP replies are not handled.
_Avoid_: unsubscribe (email only), block

**Opt-out Code**:
A Member's 10 random alphanumeric characters in their opt-out link: set when they are created, never changed, unique across Tenants. It opts that Member out or back in at their Tenant, and does nothing else: it signs no one in and shows nothing of the Member. It stays in the Customer API's database.
_Avoid_: opt-out token (a Member Token is something else)

**Voucher**:
What the Tenant's staff define and Campaigns, Automations and Rewards give to Members (ADR-041): a *Discount Voucher*, a *Cash Voucher*, a bonus points Voucher or a *Line-level Voucher*. Each Member given one gets their own copy in their Wallet, and uses it once, on one mobile app order. Its terms are fixed once it is first issued; its caps can change. Create Voucher makes it active at once; a *Draft* is an unfinished save from the builder, which may lack its terms and is never issued, tested or offered (ADR-041 §3); only an active one is issued; a paused one is not issued, but its copies can still be used; an ended one is final, and its unused copies leave the Wallets. Its caps limit its copies in total and per Member. Each copy can be used from the Voucher's first to last day, or for some days from its issue, or to the end of the month it was issued. Not used at the POS or in the mini program.
_Avoid_: Promotion (a Menu discount open to everyone, owned by POS), coupon, code (a code typed in is not a Voucher yet)

**Voucher Stage**:
Where a Voucher is in its life, as every list and page names it: Draft, Ready, Scheduled, Running, Paused or Ended. An active Voucher is Ready, Scheduled or Running.
_Avoid_: status (only draft, active, paused or ended)

**Ready**:
An active Voucher that has started, has never been issued, and nothing gives it or will: no launched Campaign that has not ended, no Automation that is on, no Reward in the shop, no Tier's or referral's reward. Created and waiting to be put in a Campaign.

**Scheduled** (Voucher):
An active Voucher whose first day is still to come, or that, never issued and given by nothing now, waits for a Scheduled Campaign's first send. It starts on the earlier of the two; a Campaign with no send scheduled yet leaves its day unset.

**Discount Voucher**:
A Voucher that lowers the price: an amount or a percentage off the bill, or off some menu items' lines, before service charge and tax, with a minimum spend and, for a percentage, a maximum discount. One per order; whether it goes with a POS promotion is the Tenant's setting. It lowers Net Sales (`voucher_discount`).
_Avoid_: cash voucher, credit

**Line-level Voucher**:
A Voucher worked out on the order's lines, their quantities and unit prices, as the app sends them (ADR-041 §1, V13a): Buy 1 Free 1, Buy X Get Y, Free Item, Member Price or Bundle. Its deal names menu items, not an amount; it makes the cheapest unit free (the dearest at a Member Price), once per use, and answers what comes off each line, adding up to its discount. A stackable one may be used more than once on one order, each use its own copy and the next whole set of units (V14); one that is not, once per order. The items must be in the cart: the CDP adds no line and knows no menu prices. It lowers Net Sales as a Discount Voucher does.
_Avoid_: promotion, combo (POS's), line discount (a POS promotion's)

**Cash Voucher**:
A Voucher that pays: a fixed amount, one of the order's payment methods after tax, like cash. Several can pay one order. A value larger than what is left to pay is forfeited. It does not lower sales; what it paid is the order's `cash_voucher_paid`, and earns points only when the Tenant says so.
_Avoid_: discount, gift card (it has no balance), store credit

**Voucher Settings**:
The Tenant's choices for its Vouchers (ADR-041): whether a Discount Voucher can be used with a POS promotion, whether what Cash Vouchers paid earns points and counts toward Tiers, and whom to email when an Automation skips Members at a Voucher's cap.
_Avoid_: Voucher terms (a Voucher's own)

**Offer**:
What a Campaign or an Automation gives the Members it reaches, besides its message: a Voucher or a Profile Offer. One per Campaign; to give two, staff run two Campaigns at the same Segment (slice 13g).
_Avoid_: promotion, reward (a Reward is sold for points), incentive

**Offer Issue**:
Giving an Offer to the Members a Broadcast or an Automation run reached, at one moment, keyed by what gave it so it happens once: copies of a Voucher in their Wallets, or a points offer recorded against each Member, open for its days from the day it went out. Each live Member gets a Voucher's copy whatever copies of it they hold already (slice 13e), unless they have its per-Member limit, and are counted; a Broadcast that needs more copies than the Voucher's cap leaves is refused whole, and an Automation run gives copies while any are left and skips the rest, counted (ADR-041); a Profile Offer leaves out Members whose profile is complete, and counts them. Anonymised Members are never reached. It sends no message. A Direct to Wallet Voucher has one running Offer Issue of its own (`wallet:{id}`), which each copy made at a hold joins (ADR-049). Called a Voucher Issue before slice 13g.
_Avoid_: send, distribute, grant, Voucher Issue (now one kind of it)

**Profile Offer**:
An Offer of points for completing the profile (first and last name, email, birthday and gender) in the mobile app. A Member it reached earns the points when their own edit completes the profile while it is open, from the one that went out last if several are. A Member earns profile points once, ever; staff's edits never earn them. Its results are completions and their cost, not sales: it buys data.
_Avoid_: points grant, sign-up bonus

**Wallet**:
A Member's unused copies of Vouchers that have not ended or expired (each copy by its own last day), which the mobile app shows. It may hold several copies of one Voucher, bought or issued, and lists the Voucher once with their count. The app holds a Voucher on an order, and the CDP picks which copy by its credit order: a Campaign's or an Automation's first, the newest first, then bought ones, the oldest first (ADR-034). For an order, each Voucher says whether it applies, and why not. It also lists each Direct to Wallet Voucher the Member is among those for, while it is active and its days run, though they hold no copy of it.
_Avoid_: points balance (points are in the Points Ledger), coupon book

**Direct to Wallet**:
A way Members get a Voucher (v1.1's Distribution, ADR-049): every Member it is for (Who Can Use It, as they are now) has it in their Wallet while it is active, from its first day to its last, or Until Paused, with nothing to claim; nothing else gives it out. The CDP makes the Member's copy when the app holds it on an order and they have no free one, while copies are left under its total cap; Vouchers Issued and its total cap count those copies, and it has no Use Rate or Outstanding. Pausing it takes it out of Wallets until resumed. Its terms are fixed once it is in Wallets.
_Avoid_: auto-issue, member offer (v1.1's internal name), push voucher

**Promo Code**:
A way Members get a Voucher (v1.1's Distribution, ADR-050): a Member enters a code in the Mobile App, which puts a copy in their Wallet, used as any copy is; the POS takes no code, and nothing else gives such a Voucher out. Its codes are one *shared code* every Member enters, or *unique codes*, each collected once, made in *Code Batches*: the first when it is created, then one per place it is shared (Add Voucher Codes), each with a prefix. A code is the Tenant's forever, whatever its Voucher's state. Who Can Collect the Code is any Member, new Members only (joined after the code went live) or existing Members only. Each Member collects a Voucher once, by any of its codes, and only while it runs (not paused, ended or before its first day); five unknown codes in a row, within an hour, lock code entry for 15 minutes.
_Avoid_: coupon, discount code (a code collects a Voucher, it takes nothing off), the Voucher's Code (its own identifier)

**Loyalty Programme**:
A Tenant's rules for points: whether it is on, the points earned per RM1 collected, its Tiers, how long points last, and the Points-to-cash rate. Saving it adds a new version and never changes an old one; an order earns under the version in force when it was completed, and an order completed while the programme was off never earns. Off until the Tenant turns it on.
_Avoid_: scheme, plan, settings (fine for the page)

**Tier**:
A named level of a Loyalty Programme, reached by the amount a Member collected over the last 12 months, that multiplies their earning rate. A Member moves up at once, keeps a Tier for 12 months, and is then reviewed. A Tier Move records each change.
_Avoid_: level, status, rank

**Points Ledger**:
The append-only record of every change to a Member's points balance, each with its reason, and of which Points Lots each change took from or gave back to.
_Avoid_: points table, wallet

**Points Lot**:
Points credited together, by one earning or adjustment, and what is left of them. Each lot expires on its own date, set by the programme when it was earned; spending and expiry take from the lots that expire first. A Give-back returns points to the lots they were spent from, with their dates.
_Avoid_: batch, bucket

**Give-back**:
What a void or refund of an order returns of what was spent on it: the points held on it, in the share of what the order collected that was refunded (all of them on a void), to the Points Lots they came from; and the copy of a Voucher it used, unused again, on a void or a full refund only. Points that come back past their date expire at once. A newer completion that un-voids the order takes them again. Points spent on a Reward stay spent: its copy is what comes back. Separate from what the order earned, which a void or refund takes back.
_Avoid_: reversal, restore, refunded points

**Reservation**:
Something held on one order until the order is reported completed: points, for Points-to-cash on a mini program order, or a copy of a Voucher, on a mobile app order: one Discount Voucher, and any number of Cash Vouchers. The completed order spends or uses it. The Member may release it before then, and one that is neither expires; a completed order that lists it still confirms it, since it was paid with the discount.
_Avoid_: hold (fine in speech), lock, pending redemption

**Points Liability**:
What a Tenant's outstanding points would take off bills if Members spent them all, at the programme's Points-to-cash rate now: an estimate on the loyalty analytics, not an accounting figure. It includes points that may expire before they are spent.
_Avoid_: points cost, provision

**Cash Use**:
One Points-to-cash spend: the points a completed order spent as money off it, on the order's channel. Points Used splits into Cash Uses and Reward exchanges; the Cash Uses drawer on Points Used counts them and values them at the programme's rate now.
_Avoid_: cash redemption, cashback

**Redemption Rate**:
Points used in a period as a share of the points issued in it, on Loyalty Performance; none when nothing was issued. Points used may have been issued before the period, so it can pass 100%.
_Avoid_: burn rate, usage rate

**Tier Move**:
A Member's tier changing, on the day it happens, with its reason: they *reached* a tier by their 12-month amount (or their first tier), the yearly *review* gave them another, or the *programme* dropped their tier. Up or down follows the programme's tier order; a Member with no tier is on the lowest. Totals of these are what the loyalty analytics show.
_Avoid_: upgrade, downgrade (one move can be either), tier change (the Customer API's record of one)

**Points-to-cash**:
Spending points as a cash discount on a mini program order, at the programme's rate: by default 100 points take RM1 off, in whole units of 100. Each Tenant turns it on and sets the rate. A signed-in Member spends with no OTP of its own (ADR-031). The points are held on the order, and spent when the order is reported completed; the discount is on the backend's bill, not the CDP's. Offered in the mini program and the mobile app. Points are not spent at the POS.
_Avoid_: redemption code, points voucher, cashback

**OTP Challenge**:
A one-time code sent to a phone to authorise one Sign-in. It is 6 digits, lasts 5 minutes, works once and allows 5 tries; a new one for the same phone and purpose ends the open one. Only a hash of the code is kept. The right code proves the customer has the phone, and the Member's phone is then recorded as verified.
_Avoid_: PIN, password

**Sign-in**:
A customer proving their phone in the Mini Program or the mobile app with an OTP Challenge, which earns them a Member Token. A new phone is signed up by it, joining in that channel (the mini program or the app), with the consent ticked under the privacy notice; an existing Member's consent is left as it is. The CDP holds no session: the app's backend keeps the Member Token as its own. At the POS there is no Sign-in: the cashier asks for the phone.
_Avoid_: login (fine in speech), lookup, verification

**Member Token**:
What a Sign-in returns: a statement, signed by the CDP, that a phone was verified as this Member, for 12 hours when it is for the mini program and 30 days when it is for the app (contract v0.22). It names the Member and the Tenant, never the phone. Anyone can check it with the CDP's public keys. It cannot be ended early: it expires.
_Avoid_: session, access token (Keycloak's service tokens are those)

**Account**:
What a signed-in Member sees of themselves in the mobile app (not the mini program, R1): their profile, Consent per channel, loyalty standing and points history. They edit their own profile, except the phone (staff change it); each edit is on their audit trail as their own, in the app. Their Consent changes are recorded with `app` as the source; email Consent may be given before they add an email (R4).
_Avoid_: profile (staff's view of a Member), self-service (fine in speech)

**OTP Test Phone**:
A phone number listed for one environment, with a fixed code, so integrations sign in without a real phone: no SMS is sent, and it is not rate limited. Never in production.
_Avoid_: Test Phone (staff's phone for test sends), demo account, fake phone (the Fake phone is the dev screen that shows SMS and pushes)

**Test Phone**:
A phone staff list in Messaging Setup to receive test sends, with an optional name: typically their own. Send Test goes to the phones ticked (those preselected to begin with, and any typed for that test only), on each channel the message has, skipping Consent, the Quiet Hours and the Frequency Cap, and counts in no results. A push test reaches a phone only through the Member who has it, with the app; each blank is that Member's value, or its fallback for a phone no Member has. Send to Test Members puts a Voucher only in the Wallets of the Members who have the phones ticked. Ten a Tenant at most.
_Avoid_: test account (before v1.1, a Member marked for tests), OTP Test Phone, seed list

**Reward**:
One of the Tenant's Vouchers, offered for a price in points in the mobile app's reward shop (ADR-032). Exchanging it spends the points at once, as a `redeem` entry, and puts a copy of the Voucher in the Member's Wallet, used like any other copy, whatever copies of it the Member holds already. Several Rewards may sell one Voucher at their own prices, and each is offered to every Member or only to some Tiers (slice 13e); the shop shows a Member only those open to their Tier now. Points spent on a Reward are not given back if the copy is never used. A Reward may limit how many times one Member exchanges it (Redemptions per member, counting every copy it gave them) and end before its Voucher (Last day to redeem); the exchange is refused past either. Staff manage Rewards with `vouchers_rewards.manage`, for a Tenant with the `mobile_app` entitlement. Points-to-cash in the mini program is not a Reward.
_Avoid_: shop item, gift, perk, redemption (a Redeem is any spend of points)

**Ordered After**:
A Member ordering within 14 days of a marketing message they were sent. The order is credited to the latest such message's Campaign or Automation, whether or not it used a Voucher; a voided order never counts (ADR-045). Not what the message caused: those Members might have come anyway.
_Avoid_: conversion, response (Response Rate is the share of Members sent a message who Ordered After)

**Direct Attribution**:
The fallback for outreach that sends no message (ADR-045): crediting an order to a Campaign or an Automation because the order used a copy of the Voucher it issued; when one order used copies from different outreach, the one that went out last is credited (ADR-034). A voided order is never credited, nor one whose copy a Give-back returned. Not what the Campaign caused: those Members might have come anyway.
_Avoid_: conversion, ROI (ROI is the measure, not the link)

**Attributable Sales**:
The sales of the orders credited to a Campaign or an Automation, by Ordered After or Direct Attribution: their items after promotions, before the Voucher discount (a cost of the outreach, HITL 93), before service charge and tax, less refunds.
_Avoid_: Attributed Sales (its name before v1.1), revenue (ambiguous), collected (includes service charge and tax), incremental sales (it is not what the outreach caused)

**Response Rate**:
The share of the Members a Campaign or an Automation Messaged who Ordered After it.
_Avoid_: conversion rate, open rate (no message is tracked as opened)

**Total Cost**:
What a Campaign or an Automation cost: the Voucher discount given, what its Cash Vouchers paid, the points it gave (at the Loyalty Programme's Points-to-cash rate now) and its messaging cost, plus a self-promote Campaign's Promotion Spend.
_Avoid_: spend (alone), budget

**Promotion Spend**:
What staff record that promoting a self-promote Campaign cost them, outside the CDP (posters, social posts): part of its Total Cost.
_Avoid_: ad spend, budget

**Overall ROI**:
What a Campaign or an Automation returned for what it cost: (Attributable Sales − Total Cost) ÷ Total Cost (HITL 93). A cost with no sales reads −100%; with no cost there is none. Like the sales it is read from, not what the outreach caused.
_Avoid_: ROI on gross profit, margin, return (alone)

**Campaign Results**:
A Campaign's (summed over its sends, each of which has its own) or an Automation's Members Messaged, Response Rate, Attributable Sales, Total Cost by its parts, Overall ROI and opt-outs, as of the last Closed Day. A Profile Offer has no ROI: it shows its completions, their rate, and the cost of each. An announcement is judged on delivery alone.
_Avoid_: report, performance (Campaign Performance is every Campaign's and Automation's together)

**Campaign Performance**:
Every Campaign's and Automation's results together, over dates staff choose: Members Messaged, Response Rate, Attributable Sales, Total Cost and Overall ROI, each with a page of its own to compare and break down, by channel, Campaign, Campaign Type, goal, Segment or cost. A period counts the sends made in it; a self-promote Campaign sends nothing, so it is left out.
_Avoid_: campaign dashboard, campaign report, results (a single Campaign's are its Campaign Results)
