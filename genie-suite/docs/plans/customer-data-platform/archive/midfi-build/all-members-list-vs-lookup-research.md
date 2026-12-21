# All Members: full list (E) or facts-first lookup (D)? Evidence from other products

*Researched 2026-11-03 for slice 15 ([15-members-catch-up.md](slices/15-members-catch-up.md), D1, D5, D8; [member-data-design.md](member-data-design.md)). Primary sources only: vendor help centres and developer docs, DOSM, MCMC. Where only a secondary source exists, the row says so. Anything marked **Inference:** is reasoning, not a sourced fact.*

## Summary

Every product checked lets staff open a list of their customers. None of the restaurant products documents what Option E promises: name sorting, uncapped substring search on name, phone and email, and sign-ups visible at once. The restaurant tools look like Option D. Toast's Guestbook, the closest match to Genie (a restaurant group's guest list, used by managers), sorts only on facts ("Last order", "Number of orders", "Avg spend", "Avg Tip"). Its search is prefix-only ("the search MUST START with the text you enter"), its data "can take 24–48 hours to refresh", and exports for groups over 250,000 guests are limited to guests who ordered in the last six months. TouchBistro's CRM updates "every six hours" and shows a year of activity by default. StoreHub, the Malaysian POS, updates points and tiers "by midnight". The commerce and CRM tools are closer to E but have their own limits:
- Shopify has a `NAME` sort key.
- Square sorts by name by default.
- HubSpot search "matches complete words only and doesn't support substring matching".
- Salesforce searches "only the first 2,000 records in the list".

For Malaysian names, DOSM's MyCensus 2020 gives citizens as 69.4% Bumiputera, 23.2% Chinese, 6.7% Indian and 0.7% Others, and 63.5% of the population is Muslim. **Inference:** in a base of 500,000 Members, a substring search on any common token returns a few thousand to hundreds of thousands of matches, and most tokens pass 5,000 (the arithmetic is below). Examples: "Tan" about 6,800–8,400, "Muhammad" about 15,600, "Nur" about 20,000 or more, and "Bin" up to about 300,000 when names include the patronymic. The 5,000 cap would trip on these one-word searches under D. Under E they would return thousands of rows that nobody can scan, so they would not help either. An exact phone number is unique in Genie by design. A last-4-digits search returns about 50 Members (or about 250–300 as a "contains" search).

## Per-product table

"—" means the source does not say. See *Not verified* for products whose docs couldn't be reached.

| Product | Browse all? | Sort by name? | Search type | Caps / limits | New customers at once? | Source |
|---|---|---|---|---|---|---|
| **Toast** Guestbook (Toast Web) | Yes: "the master list of guests for your restaurant management group", "aggregated across every location"; "25, 50, or 100 records per page" | **No.** "Sortable columns include:" Last order, Number of orders, Avg spend, Avg Tip | Phone or email, **prefix only**: "Partial matches are accepted, but the search MUST START with the text you enter… searching for D-O-E will not match" | Export emailed; "If your restaurant management group has more than 250,000 guests, the export is limited to guests who have ordered within the past six months"; link "expires after 72 hours" | **No:** "Data refresh can take 24–48 hours" | [Toast: Guestbook](https://support.toasttab.com/en/article/Access-Your-Guest-Data-with-the-Guest-Report) |
| **Toast** POS Guest Directory / lookup | Lookup only (attach to check) | n/a | Pick one field: "Phone, Name, Email, or House account number"; "Results are filtered to the field you selected" | Needs a Manager permission | "Guestbook data can take 24–48 hours to refresh" | [Toast: Look up guest profiles on the POS](https://support.toasttab.com/en/article/Look-Up-Guest-Profiles-and-Guestbook-Data-on-the-POS) |
| **TouchBistro** Guest Engagement CRM | Guest List of "all guests who have redeemed a reward or checked in"; "by default the CRM will show you a year's worth of guest activity" | "You can click on a column header and sort by ascending or descending" (does not say which columns) | Pick one field: "(first name, last name, email, or phone number)"; widen the Date Range if a result "is long" | Access only for "Admin" or "Guest Engagement" accounts | **No:** "the data (spend, visits, etc.) on the CRM page updates every six hours" | [TouchBistro: Guest Engagement's CRM](https://help.touchbistro.com/s/article/touchbistro-loyalty-guest-reporting) (read via headless browser) |
| **Square** Customer Directory | Yes (Dashboard > Customers > Customer directory) | Default order is by name: the API's default sort is alphabetical by given and family name; the only other API sort is `created_at`. Dashboard sort options undocumented | "Search by name, phone, email, or custom fields" (feature page). API: phone exact in "E.164-compliant format" or fuzzy; **no name filter in the API** | API page size "100 records" | **Near-yes (API):** new profiles "become available in SearchCustomers and ListCustomers endpoints in less than 30 seconds" | [Square: Customer Directory](https://squareup.com/us/en/point-of-sale/features/customer-directory); [Square: groups and filters](https://squareup.com/help/us/en/article/6245-manage-customer-groups-and-filters); [Square API: Search customers](https://developer.squareup.com/docs/customers-api/use-the-api/search-customers) |
| **Lightspeed Restaurant** (K-Series) | Yes: "Customers > Customer list" | — | — | — | — | [Lightspeed: Managing customers](https://k-series-support.lightspeedhq.com/hc/en-us/articles/1260804605810-Managing-customers-in-the-Back-Office) |
| **Paytronix** (as documented by Toast) | Lookup at the register | n/a | "swipe the customer's rewards card or search by customer name/phone number/email"; "A customer's last name must be used when searching by customer name" | — | — | [Toast Central: Paytronix integration](https://intercom.help/toast-central/en/articles/9362681-get-started-with-the-paytronix-loyalty-integration) (Toast's page, not Paytronix's) |
| **StoreHub** (MY) BackOffice | Yes: "Export to CSV… all customer details" | — | "Search for the customer by name or phone number"; troubleshooting says "Search by phone number (not name)"; a "Tags" column filter | Export of "more than 10,000 records" is emailed as a zip | **Partly:** "Points and tier progress are updated by midnight" | [StoreHub: Import and export customer data](https://care.storehub.com/en/articles/5726842-how-to-import-and-export-customer-data); [StoreHub: Manage membership customers](https://care.storehub.com/en/articles/10000396-how-to-manage-membership-customers) |
| **Loyverse** Back Office | Yes: "go to 'Customers' to open your Customer base"; "Click on the customer's name from the list" | — | — (help page doesn't say) | — | — | [Loyverse: Customer base](https://help.loyverse.com/help/how-work-customer-base-back-office) |
| **Eber** (SEA loyalty) People | Yes, with "Add Filters" to build rule-based lists | — | "search by mobile number, email, name, or member ID" | Bulk actions "require Owner or Admin role permissions" | — | [Eber: Archive members](https://knowledge.eber.co/en/articles/6890366-archive-members); [Eber: Membership data](https://knowledge.eber.co/en/articles/10449531-track-and-analyse-your-membership-data) |
| **Eber** Front Desk | Lookup | n/a | "Quick member search via CRM Search and Member Lookup" | "role-based access and staff passcodes" | — | [Eber: Front Desk](https://knowledge.eber.co/en/articles/13569414-eber-front-desk) |
| **Shopify** Customers | Yes; "Customer name column… is always displayed first" | **Yes:** sort key `NAME` (also `CREATED_AT`, `UPDATED_AT`, `LOCATION`, `ID`, `RELEVANCE`); the admin lets you "select a sort criteria option" | "name, mailing address, email address, or phone number" | Export: more than 50 customers "is emailed to you"; "Exported CSV files are limited to 15 MB in size" | — | [Shopify: Customer search](https://help.shopify.com/en/manual/customers/customer-search); [Shopify: Import/export](https://help.shopify.com/en/manual/customers/import-export-customers); [Shopify API: CustomerSortKeys](https://shopify.dev/docs/api/admin-graphql/latest/enums/CustomerSortKeys) |
| **Klaviyo** Profiles | Yes: "lists profiles and their contact information, creation and update dates, and location" | Default "by creation date, newest first, unless you change the sort order" | "name, email, or **exact** phone number" | — | — | [Klaviyo: Understanding profiles](https://help.klaviyo.com/hc/en-us/articles/115005247088) |
| **Smile.io** Customers | Yes; filter, sort and export | "filter and sort your customer data" (columns not listed) | **Prefix:** "matches the start of the customer's first name", "Search does not match the middle or end of a name or email"; no phone | — | — | [Smile: Find a customer](https://help.smile.io/en/articles/9718243-find-a-customer); [Smile: Filter and export](https://help.smile.io/en/articles/4036251-filter-and-export-customers) |
| **Yotpo** Loyalty Customers | Yes: profiles "automatically synced from your eCommerce platform" | — | "email address or referral link" only | — | Synced (latency not stated) | [Yotpo: Customers page](https://support.yotpo.com/docs/loyalty-and-referrals-customers-section) |
| **Capillary** Member Care | Lookup (customer-service agent tool) | n/a | "search the customer by mobile number, email ID, name, or external ID" | — | — | [Capillary: Goodwill points & coupons](https://docs.capillarytech.com/docs/issue-goodwill-points-coupons) |
| **Antavo** | Field-level docs only | — | Fields tagged filterable can be "used for filtering in the Management UI's list filters and search fields" | — | — | [Antavo: Customers](https://docs.antavo.com/docs/customers) |
| **GrabFood** merchant loyalty (TH page) | "unifying a view of their customer base across all their outlets" (marketing page; no list docs) | — | — | — | — | [Grab: Dine-out merchant](https://www.grab.com/th/en/merchant/dine-out/) |

**Inference:** this splits into three groups.
- **Restaurant tools (Toast, TouchBistro, StoreHub)** work like Option D. Staff sort on facts, search on one field, often prefix-only, and see data that is hours to two days old.
- **Commerce and marketing tools (Shopify, Square, Klaviyo)** let staff browse and sort by name or date. Their search is still limited: exact phone in Klaviyo, prefix-only in Smile, no name filter in Square's API.
- **Enterprise loyalty (Capillary, Eber Front Desk)** offers lookup only. An agent finds one Member by an identifier.

Toast is the only restaurant product here that documents a guest list at 250,000+ scale, and it chose fact sorting, prefix search and a 24–48 hour refresh.

## CRM list views (the opposite reference point)

**HubSpot**
- Sort from a column's menu: "You can manage columns in an index view with actions such as sort, freeze, add, remove, or reorder" ([HubSpot: Customize index page columns](https://knowledge.hubspot.com/records/customize-index-page-columns)). No sort limit is documented in the UI help.
- Search: "The CRM search matches complete words only and doesn't support substring matching within a word." On phone fields "the CRM search only uses the first 10 characters in the string." For contacts it searches First Name, Last Name, Primary and Secondary Email, Phone Number and Company Name; "Other properties that contain the searched string won't be surfaced" ([HubSpot: Search your CRM](https://knowledge.hubspot.com/records/search-your-crm)).
- API: "The search endpoints are limited to 10,000 total results for any given query", and "Only one sorting rule can be applied to any search" ([HubSpot API: Search](https://developers.hubspot.com/docs/api-reference/search/guide)).
- Filters: "if the object has more than two million associations, cross-object filtering will be unavailable" ([HubSpot: View and filter records](https://knowledge.hubspot.com/records/view-and-filter-records)).

**Salesforce (Lightning list views)**
- Sort: "You can sort any list view by 1 field column, and in Lightning Experience, you can sort a list view by up to 5 columns" ([Salesforce: Sort List Views](https://help.salesforce.com/apex/HTViewHelpDoc?id=basics_sorting_list_views.htm)).
- Unsortable fields: "List views can't be sorted by encrypted fields"; "If you have more than 2 million Salesforce users, you can't sort list views for the Users object"; "Text fields are sorted one character at a time, so text fields containing numbers can appear out of order" ([Salesforce: Considerations for List Views](https://help.salesforce.com/apex/HTViewHelpDoc?id=basics_list_views_lex_considerations.htm)).
- Size: "Sometimes all the results for a set of filters are too large to calculate and display in a reasonable time period", and "You can select up to 200 records in a list view at a time" (same page).
- Search: "When you search a list view, only the first 2,000 records in the list are searched." "Generally, formula fields, lookup fields, derived fields, and non-text fields such as number and currency aren't searchable" ([Salesforce: Search List Views](https://help.salesforce.com/apex/HTViewHelpDoc?id=basics_search_list_views_lex.htm)).

**Inference:** even the general-purpose CRMs don't offer what E promises. HubSpot has no substring search. Salesforce searches a list view only within its first 2,000 records and won't sort encrypted fields. Both treat sorting by name as normal, because a sales rep's list is tens to thousands of contacts they own, not a 500,000-row consumer base.

## Malaysian name frequency, with arithmetic

### Official base rates (DOSM, MyCensus 2020)

- Citizens: "Bumiputera 69.4%", "Chinese 23.2%", "Indian 6.7%", "Others 0.7%". Nationality: "Citizen 91.7%", "Non-citizen 8.3%". Religion: "Muslim 63.5%", "Buddhist 18.7%", "Christian 9.1%", "Hindu 6.1%". Sex: "Male 52.3%", "Female 47.7%". All "Data as of MyCensus 2020" ([OpenDOSM Kawasanku, Malaysia](https://open.dosm.gov.my/dashboard/kawasanku), read via headless browser).
- "Bumiputera population includes Malays, Orang Asli, Sabah Bumiputera and Sarawak Bumiputera ethnics", so it is not all Malay or Muslim. The population is "91.7 per cent of Citizens amounting to 29.8 million" ([DOSM: Key Findings, Administrative District](https://www.dosm.gov.my/site/downloadrelease?id=key-findings-population-and-housing-census-of-malaysia-2020-administrative-district&lang=English)).
- Urban population (closer to a restaurant chain's Members): "Bumiputera (62.6%), Chinese (28.6%), Indians (8.1%), Others (0.7%) and Non-citizens (7.6%)" ([DOSM: Key Findings, Urban and Rural](https://www.dosm.gov.my/uploads/release-content/file_20260331081848.pdf)).

### Naming conventions (sourced)

- Malay names carry a patronymic: "bin names for men's names and binti for women's names behind the person's name". Muhammad "is recognized as an element of the popular name and is, therefore, the most common male name in Malaysia". Nur "can be recognized as the element of the most popular female name in Malaysia" ([Widodo et al., *Frontiers in Sociology*, 2023](https://www.frontiersin.org/journals/sociology/articles/10.3389/fsoc.2023.1292848/full)).
- JPN (reported by Sinar Harian, citing Bernama, 26 Mar 2025): "Muhammad, Abdullah, Abdul, Nur, Siti, dan Nurul menjadi nama yang paling banyak didaftarkan dalam rekod Jabatan Pendaftaran Negara (JPN) setakat ini" ("…are the names most registered in JPN records so far"). New registrations may not use "ringkasan nama seperti D, Mohd, Abd, M" (abbreviations such as Mohd), so *Mohd* belongs to older adults' names ([Sinar Harian](https://www.sinarharian.com.my/article/719702/berita/nasional/muhammad-abdul-siti-nur-nama-paling-banyak-didaftar-jpn)). This is news reporting of an official statement; Bernama's own article is paywalled.
- **No official or academic table of Malaysian Chinese surname shares was found.** The only national counts are Forebears' ([surnames](https://forebears.io/malaysia/surnames), [forenames](https://forebears.io/malaysia/forenames)). Forebears is an aggregator that doesn't say where its data comes from or what year it covers, and it lists honorifics such as "Encik" and "Puan" as forenames. **Treat its numbers as rough.** Forebears gives: Tan 1:73, Lim 1:87, Lee 1:87, Wong 1:102 (surnames); Muhammad 1:32, Nur 1:39, Nurul 1:66, Ahmad 1:91 (forenames); "bin Ahmad" 1:149, "binti Ahmad" 1:155 (surname field). It has no entry for "Mohd".

### Estimates for a 500,000-Member base

**Inference** throughout. Assumptions:
- Members are citizens, with either the national mix (scenario N) or the urban mix (scenario U).
- A "match" is a case-insensitive substring hit on first name plus last name. Genie indexes that with a trigram (`members_name_trgm` in `apps/cdp/database/migrations/customer/2026_10_21_000000_create_member_tables.php`).

Each threshold is the share of the relevant group needed to reach 5,000 matches, which is 1% of the base. This doesn't depend on Forebears.

**Chinese surnames.**
- Chinese Members: N = 500,000 × 23.2% = **116,000**; U = 500,000 × 28.6% = **143,000**.
- A surname passes 5,000 if it is held by more than 5,000 / 116,000 = **4.3%** of Chinese Members (N), or 5,000 / 143,000 = **3.5%** (U).
- Forebears' rates as a share of Chinese: Tan 1/73 = 1.37% of all Malaysians ÷ 0.232 = **5.9%** of Chinese; Lim and Lee 1/87 = 1.15% ÷ 0.232 = **4.95%**; Wong 1/102 = 0.98% ÷ 0.232 = **4.2%**.

| Token | N: 116,000 × share | U: 143,000 × share | Over 5,000? |
|---|---|---|---|
| Tan (5.9%) | ≈ 6,800 | ≈ 8,400 | Yes |
| Lim (4.95%) | ≈ 5,700 | ≈ 7,100 | Yes |
| Lee (4.95%, plus Lee as a forename 1:364 ≈ 1,400) | ≈ 7,100 | ≈ 8,500 | Yes |
| Wong (4.2%) | ≈ 4,900 | ≈ 6,000 | Borderline (N) / yes (U) |

These are surname-only counts, so the substring counts are higher. "tan" also matches *Intan*, *Sultan*, *Tang*, *Stanley*. "lim" also matches *Halim*, *Salim*, *Halimah*, *Muslim*. "lee" also matches *Leela*, *Kathleen*, *Ashlee*.

**Malay / Muslim tokens.**
- Muslim-named Members: 55%–63.5% of the base = **275,000–317,500**. The low end allows for urban mixes and non-Muslim Bumiputera; the high end is DOSM's national Muslim share.
- About half are male (DOSM: 52.3% male) = **137,500–158,750** men, and about the same number of women.
- A male-only token such as "Muhammad" or "Mohd" passes 5,000 if more than 5,000 / 158,750 = **3.1%** to 5,000 / 137,500 = **3.6%** of Muslim men carry that exact spelling. "Nur" passes on the same share of Muslim women.

| Token | Estimate (Forebears rate × 500,000, or structural) | Over 5,000? |
|---|---|---|
| Muhammad | 500,000 / 32 ≈ **15,600**. That is about 9.8% of Muslim men, against the 3.1–3.6% threshold. Spellings split it: *Mohamad* (1:50), *Muhamad* (1:70) and *Mohammad* (1:122) don't contain "muhammad" | Yes, about 3× over |
| Mohd | Can't be estimated (not in Forebears). JPN has barred it for new registrations, so it appears only for older adults | Probably; it needs only 3.1–3.6% of Muslim men |
| Ahmad | As a forename 500,000 / 91 ≈ 5,500; plus "bin/binti Ahmad" ≈ 3,400 + 3,200; plus Ahmad as a surname ≈ 1,000 → **≈ 13,100** | Yes |
| Nur | "Nur" 500,000 / 39 ≈ 12,800, plus "Nurul" 500,000 / 66 ≈ 7,600 (contains "nur") → **≈ 20,400+** | Yes, about 4× over |
| Bin | When names include the patronymic, every Muslim man ("bin") and woman ("binti" contains "bin") matches: **≈ 275,000–317,500**. Genie's names are self-entered first and last names, so most won't include it. It passes 5,000 if more than 5,000 / 275,000 = **1.8%** of Muslim-named Members type it | Yes, unless almost no one types the patronymic |
| Binti | Muslim women who type it: up to ≈ 137,500–158,750; passes 5,000 if more than ≈ 3.1–3.6% do | Probably |

**Inference: what this means for D and E.** Most one-word searches on a common Malaysian name token match more than 5,000 Members, so D's cap would trip and ask staff to narrow the search. Under E the same search returns thousands of rows: at 100 a page that is 50 or more pages. Staff can't use that list without adding a filter or a second name word, and the second word is what D's prompt asks for anyway. E's advantage for these searches is mainly that the list is complete and can be sorted, not that staff find the Member faster.

## Phone search

- **Format (MCMC).** Mobile numbers are "01Y" plus a "Seven Digit Subscriber Number" or an "Eight Digit Subscriber Number", where Y is "0 to 4 and 6 to 9"; "01YZ" with Y = 5 is "designated to other mobile service providers". "The Access Code is the digit '0'". Malaysia's country code is "60", and the national significant number may be at most 13 digits under E.164 ([MCMC: Numbering and Electronic Addressing Plan, 2023](https://www.mcmc.gov.my/skmmgovmy/media/General/registers/Numbering-and-Electronic-Addressing-Plan.pdf), §6.2, §9.2). A local number is therefore 10 or 11 digits (`012-345 6789`, `011-2345 6789`), and the E.164 form is `+60` followed by 9 or 10 digits.
- **Uniqueness in Genie.** A Member is "identified by Tenant + normalised phone. The phone is unique among the Tenant's Members who are not deleted" ([apps/cdp/CONTEXT.md](../../../../../apps/cdp/CONTEXT.md), *Member*). An exact phone match returns at most one Member, by design.
- **How other products search phones.** Klaviyo wants the "exact phone number". Square matches exactly on "the complete phone number in E.164-compliant format" or fuzzily after it "removes non-numeric characters". Toast: "Phone numbers can be entered without spaces or dashes", prefix match. HubSpot uses only "the first 10 characters". StoreHub's help tells staff to "Search by phone number (not name)" when names are spelt differently (sources in the tables above).

**Inference: partial-phone arithmetic.** Assume subscriber digits are roughly uniform; the fixed `01` prefix is not.
- **Last 4 digits, as a suffix:** 500,000 / 10⁴ ≈ **50 Members**. That's one or two pages, which works at the counter.
- **4 digits anywhere in the number ("contains"):** a 10–11-digit number has about 5–6 four-digit windows of non-fixed digits, so the chance a number contains a given 4 digits is about 5–6 × 10⁻⁴, which is **≈ 250–300 Members**.
- **Last 3 digits:** ≈ 500. **3 digits anywhere:** ≈ 6–7 × 10⁻³ × 500,000 ≈ **3,000–3,500**, still under 5,000.
- **Last 6 digits:** ≈ 0.5 Members, so effectively unique.
- **A prefix such as "012":** matches everyone on that network's range, which is a large share of the base and could exceed 5,000.

Under D, phone fragments of three or more subscriber digits stay below the 5,000 cap. Only a bare prefix or one or two digits would trip it.

## Staff tasks (what each role does with the list)

- **Front of house: look up one guest while serving.** Toast's POS lookup opens "so you can attach a guest to the check… so your staff can see tags, notes, and past orders while serving the guest". Staff pick one field ("Phone, Name, Email, or House account number"), and the Guest Directory needs a Manager permission ([Toast POS lookup](https://support.toasttab.com/en/article/Look-Up-Guest-Profiles-and-Guestbook-Data-on-the-POS)). Paytronix at a Toast register: "swipe the customer's rewards card or search by customer name/phone number/email" ([Toast Central](https://intercom.help/toast-central/en/articles/9362681-get-started-with-the-paytronix-loyalty-integration)). StoreHub's POS shows tier and points read-only: "Editing customer points and details is only available in BackOffice" ([StoreHub](https://care.storehub.com/en/articles/10000396-how-to-manage-membership-customers)). Eber Front Desk: "Quick member search via CRM Search and Member Lookup" ([Eber](https://knowledge.eber.co/en/articles/13569414-eber-front-desk)).
- **Customer service: find a Member by an identifier and fix something.** Capillary Member Care agents "search the customer by mobile number, email ID, name, or external ID" before issuing goodwill points ([Capillary](https://docs.capillarytech.com/docs/issue-goodwill-points-coupons)).
- **Marketing and managers: find groups by facts, then act on them.** TouchBistro's suggested filters are "We Miss You" ("historically been big spenders, but haven't visited… recently"), "We Love You" ("visit frequently and/or have spent a lot recently… a unique VIP experience"), "New Guests", "Birthdays" and "Loyalty Club". The results can be sent a promotion, exported ("Click Export if you want to export this search as a CSV file") or tagged ([TouchBistro CRM](https://help.touchbistro.com/s/article/touchbistro-loyalty-guest-reporting)). Toast's segments: "Each segment is a filter you can apply with a single select", then "Download list" ([Toast Guestbook](https://support.toasttab.com/en/article/Access-Your-Guest-Data-with-the-Guest-Report)).

**Inference:** the documented tasks are (a) find one known guest by phone, name or card, and (b) find a group by behaviour (VIPs, lapsed, new, birthdays), then promote, tag or export it. None of the sources describes staff browsing an A–Z list of names. VIPs are found by spend and visit facts, which D sorts on, not by sorting names.

## Not verified

- **Qashier** help centre (support.qashier.com): Cloudflare blocked both WebFetch and a headless browser (HTTP 403). Search snippets mention a QashierHQ customer export and POS search "by entering the phone number or name", but none of it was read.
- **Slurp!** (Silentmode): no public help centre found; only directory listings.
- **GrabFood / GrabMerchant**: no help article on a merchant customer list, only the TH marketing page quoted above.
- **Thanx**, **Punchh (PAR)**, **Paytronix** (own docs): no public help pages found; the merchant help appears to need a login. The Paytronix row uses Toast's integration article.
- **Comarch Loyalty Management**: no public user docs on member search found.
- **Square Dashboard sort options**: only Square Community threads (not read) say the directory sorts by first name with no other sort. The help centre doesn't document dashboard sorting.
- **Lightspeed Restaurant** search, sort and filters on the Customer list: the help article covers navigation only.
- **Loyverse** search fields: a search snippet says name, email or phone, but the fetched help page doesn't say.
- **Antavo** customer-list filter operators and case sensitivity: a search snippet described them, but the fetched page covers fields only.
- **Malaysian Chinese surname shares** from an official or academic source: none found; the estimates use Forebears (see its caveats). Figures circulating in Chinese-language reposts (e.g. 陈 2,511,818) have no stated source and were not used.
- **JPN name counts**: Bernama's article is paywalled. Gempak reports "Muhammad merekodkan 6,603 pendaftaran dan Nur sebanyak 3,926" for 2024–2025 without saying what was counted (full name, first element, or something else), so it isn't used.
- **HubSpot UI sort limits**: none documented; only the API's 10,000-result and one-sort-rule limits.

## Sources

Restaurant, POS and loyalty
- Toast, Guestbook: https://support.toasttab.com/en/article/Access-Your-Guest-Data-with-the-Guest-Report
- Toast, POS guest lookup: https://support.toasttab.com/en/article/Look-Up-Guest-Profiles-and-Guestbook-Data-on-the-POS
- Toast Central, Paytronix integration: https://intercom.help/toast-central/en/articles/9362681-get-started-with-the-paytronix-loyalty-integration
- TouchBistro, Guest Engagement's CRM: https://help.touchbistro.com/s/article/touchbistro-loyalty-guest-reporting
- Square, Customer Directory: https://squareup.com/us/en/point-of-sale/features/customer-directory
- Square, groups and filters: https://squareup.com/help/us/en/article/6245-manage-customer-groups-and-filters
- Square, Franchisor Customer Directory: https://squareup.com/help/us/en/article/8382-franchisor-customer-directory-for-square-for-franchises
- Square API, Search customers: https://developer.squareup.com/docs/customers-api/use-the-api/search-customers
- Lightspeed K-Series, Managing customers: https://k-series-support.lightspeedhq.com/hc/en-us/articles/1260804605810-Managing-customers-in-the-Back-Office
- StoreHub, Import and export customer data: https://care.storehub.com/en/articles/5726842-how-to-import-and-export-customer-data
- StoreHub, Manage membership customers: https://care.storehub.com/en/articles/10000396-how-to-manage-membership-customers
- Loyverse, Customer base: https://help.loyverse.com/help/how-work-customer-base-back-office
- Eber, Archive members: https://knowledge.eber.co/en/articles/6890366-archive-members
- Eber, Membership data: https://knowledge.eber.co/en/articles/10449531-track-and-analyse-your-membership-data
- Eber, Front Desk: https://knowledge.eber.co/en/articles/13569414-eber-front-desk
- Grab, Dine-out merchant (TH): https://www.grab.com/th/en/merchant/dine-out/
- Capillary, Goodwill points & coupons: https://docs.capillarytech.com/docs/issue-goodwill-points-coupons
- Antavo, Customers: https://docs.antavo.com/docs/customers

Commerce and marketing
- Shopify, Customer search: https://help.shopify.com/en/manual/customers/customer-search
- Shopify, Import/export customers: https://help.shopify.com/en/manual/customers/import-export-customers
- Shopify API, CustomerSortKeys: https://shopify.dev/docs/api/admin-graphql/latest/enums/CustomerSortKeys
- Klaviyo, Understanding profiles: https://help.klaviyo.com/hc/en-us/articles/115005247088
- Smile.io, Find a customer: https://help.smile.io/en/articles/9718243-find-a-customer
- Smile.io, Filter and export: https://help.smile.io/en/articles/4036251-filter-and-export-customers
- Yotpo, Customers page: https://support.yotpo.com/docs/loyalty-and-referrals-customers-section

CRM
- HubSpot, Search your CRM: https://knowledge.hubspot.com/records/search-your-crm
- HubSpot, Customize index page columns: https://knowledge.hubspot.com/records/customize-index-page-columns
- HubSpot, View and filter records: https://knowledge.hubspot.com/records/view-and-filter-records
- HubSpot API, Search: https://developers.hubspot.com/docs/api-reference/search/guide
- Salesforce, Sort List Views: https://help.salesforce.com/apex/HTViewHelpDoc?id=basics_sorting_list_views.htm
- Salesforce, Considerations for List Views: https://help.salesforce.com/apex/HTViewHelpDoc?id=basics_list_views_lex_considerations.htm
- Salesforce, Search List Views: https://help.salesforce.com/apex/HTViewHelpDoc?id=basics_search_list_views_lex.htm

Statistics, naming, numbering
- OpenDOSM Kawasanku (MyCensus 2020, Malaysia): https://open.dosm.gov.my/dashboard/kawasanku
- DOSM, Key Findings Census 2020, Administrative District: https://www.dosm.gov.my/site/downloadrelease?id=key-findings-population-and-housing-census-of-malaysia-2020-administrative-district&lang=English
- DOSM, Key Findings Census 2020, Urban and Rural: https://www.dosm.gov.my/uploads/release-content/file_20260331081848.pdf
- Widodo et al. (2023), *Frontiers in Sociology*: https://www.frontiersin.org/journals/sociology/articles/10.3389/fsoc.2023.1292848/full
- Sinar Harian (citing Bernama and JPN), 26 Mar 2025: https://www.sinarharian.com.my/article/719702/berita/nasional/muhammad-abdul-siti-nur-nama-paling-banyak-didaftar-jpn
- Gempak (JPN figures, not used): https://gempak.com/berita/nama-klasik-seperti-husin-kamarudin-kassim-tidak-lagi-menjadi-pilihan-ibu-bapa-penunuran-ini-adalah
- Forebears, Malaysia surnames (secondary): https://forebears.io/malaysia/surnames
- Forebears, Malaysia forenames (secondary): https://forebears.io/malaysia/forenames
- MCMC, Numbering and Electronic Addressing Plan (2023): https://www.mcmc.gov.my/skmmgovmy/media/General/registers/Numbering-and-Electronic-Addressing-Plan.pdf
