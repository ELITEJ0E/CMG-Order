# Slice W11: Loyalty Rules, Points-to-voucher, Referrals, Banners (slice map)

Plan: [plan.md](./plan.md), row W11. Pages: `Pages/Loyalty/{Settings,Edit,Tier}.vue`, `Pages/Rewards/*`, `Pages/Referrals/*` (Rules, Edit, All), `Pages/Content/*`. W4 built the settings view section components: move **Loyalty Rules** and **Referral Rules** onto them here. Referral Rules: each section's Edit opens its own dialog that saves in place with Undo (the toast's Undo exists: `CdpLayout.vue` `flash.undo`), retiring the one-page form at `/referrals/rules/edit` (redirect it to the view); the programme's on/off switch acts at once (LR-19, LR-22). `followon-inventory.md:257` scoped this out of the follow-on; it is in scope now.

## Gap rows

loyalty-referrals-content.md · ## Loyalty Performance (`rewards.html` → `js/pages/Loyalty/Analytics.vue`, /loyalty/analytics)
| LR-2 | The rows of Points In and Out don't open points-issued, used, expired or outstanding. They have no role="link" and no › chevron. | P/rewards.html:79-89 | js/pages/Loyalty/Analytics.vue:235 | UI only | S |

loyalty-referrals-content.md · ## Loyalty Rules (`loyalty-settings.html` → `js/pages/Loyalty/Settings.vue`, /loyalty)
| LR-12 | Each section heading lacks its scope line. Points Settings: "How members earn and spend points, at every outlet." Tier Settings: "How members reach, keep and lose each tier." Related Reward Pages: "Rewards set on their own pages." (Settings Rules S1 to S5, 28 Nov.) | P/loyalty-settings.html:47,57,64,68 | js/pages/Loyalty/Settings.vue:97,154,180 | UI only | S |

loyalty-referrals-content.md · ## Loyalty Rules (`loyalty-settings.html` → `js/pages/Loyalty/Settings.vue`, /loyalty)
| LR-13 | Edit belongs on each section's heading, as a neutral "Edit" with aria-label "Edit Points Settings" or "Edit Tier Settings". Ours has "Edit Rules" in the card footer. | P/loyalty-settings.html:52,57,64 | js/pages/Loyalty/Settings.vue:148,174 | UI only | S |

loyalty-referrals-content.md · ## Loyalty Rules (`loyalty-settings.html` → `js/pages/Loyalty/Settings.vue`, /loyalty)
| LR-14 | The Refer a Friend row in Related Reward Pages states the actual rewards: "<reward> to the referrer, <reward> to the new member". Ours shows the generic "What the referrer and the new member get". | P/loyalty-settings.html:69 | js/pages/Loyalty/Settings.vue:193-194 | existing data: the referral rules (`Referrals`) and Voucher names | S |

loyalty-referrals-content.md · ## Loyalty Rules (`loyalty-settings.html` → `js/pages/Loyalty/Settings.vue`, /loyalty)
| LR-15 | Related Reward Pages needs two more rows. Birthday Treat ("A voucher in the member's birthday month, by tier") goes to the Birthday Treat Campaign. Complete Your Profile ("<voucher> once, when name, birthday and email are filled in") goes to the Profile Reward. Order the rows Refer a Friend, Birthday Treat, Complete Your Profile, Points to Voucher; ours puts Points to voucher first. | P/loyalty-settings.html:68-72 | js/pages/Loyalty/Settings.vue:179-201 | existing data: the Automation with `AutomationTrigger::Birthday` and the one with `ProfileCompleted`, and its offer (`ProfileOffers`, `OfferKind::Profile`) | M |

loyalty-referrals-content.md · ## Loyalty Rules (`loyalty-settings.html` → `js/pages/Loyalty/Settings.vue`, /loyalty)
| LR-16 | What Members See lacks the referral line ("Refer a friend: you get … when they place their first order; they get …", Mobile App only). It also lacks "We check the mobile number of each new member; accepting an invite is not marketing consent." | P/loyalty-settings.html:214-215 | js/components/loyalty/MembersSee.vue (none) | existing data: the referral rules | S |

loyalty-referrals-content.md · ## Points-to-voucher (`rewards-catalogue.html` → `js/pages/Rewards/Index.vue`, /rewards)
| LR-17 | The page has no period picker. Redemptions ("Times members claimed it with points, in the chosen dates"), Used and Points Spent should count within the chosen dates; ours counts over the Reward's lifetime. | P/rewards-catalogue.html:12,28 | js/pages/Rewards/Index.vue:46,81 | existing data: Reward exchanges by date (member vouchers; `point_entries.member_voucher_id`) | M |

loyalty-referrals-content.md · ## Points-to-voucher (`rewards-catalogue.html` → `js/pages/Rewards/Index.vue`, /rewards)
| LR-18 | Status should be the second default column, as v1.1's `VM.listCols` has it; F5 already moved it there on All Vouchers. Ours puts it last. | P/rewards-catalogue.html:26 | js/pages/Rewards/Index.vue:106 | UI only | S |

loyalty-referrals-content.md · ## Referral Rules (`referral-rules.html` → `js/pages/Referrals/Rules.vue`, `Edit.vue`, /referrals/rules, /referrals/rules/edit)
| LR-19 | Referral Programme should be a section of its own, shown always. It holds one row, "Members Can Refer Friends", with a switch that acts at once. The toast reads "Referral programme turned on/off", with Undo. When off, the row reads "Members cannot send invites. Saved rules are kept." Ours shows an On/Off chip, inside Who Qualifies when on, and turns the programme on or off only through the form's SwitchCard. | P/referral-rules.html:47-48,61 | js/pages/Referrals/Rules.vue:44-62; js/pages/Referrals/Edit.vue:166 | existing data: referral rules (`Referrals`); a new switch endpoint with undo | M |

loyalty-referrals-content.md · ## Referral Rules (`referral-rules.html` → `js/pages/Referrals/Rules.vue`, `Edit.vue`, /referrals/rules, /referrals/rules/edit)
| LR-20 | Each section heading lacks its scope line. Referral Programme: "Members invite friends from the Mobile App." Who Qualifies: "Who can refer, and the first order that counts." Rewards: "What each side gets once the first order counts." Limits: "Caps and checks on every referral." | P/referral-rules.html:47,50,52,54 | js/pages/Referrals/Rules.vue:69,96,126 | UI only | S |

loyalty-referrals-content.md · ## Referral Rules (`referral-rules.html` → `js/pages/Referrals/Rules.vue`, `Edit.vue`, /referrals/rules, /referrals/rules/edit)
| LR-21 | The Referrer and New Member rows should state the reward, or "No Reward". They should have no On/Off chips: only the programme switch carries a state. | P/referral-rules.html:16-17,53 | js/pages/Referrals/Rules.vue:107,119 | UI only | S |

loyalty-referrals-content.md · ## Referral Rules (`referral-rules.html` → `js/pages/Referrals/Rules.vue`, `Edit.vue`, /referrals/rules, /referrals/rules/edit)
| LR-22 | Each section's heading gets an Edit button that opens a dialog. The dialogs: Edit Who Qualifies (md), where Who Can Refer options gain subs such as "Members at Gold, Platinum", with Minimum First Order and Within Days of Joining. Edit Rewards (md), a segmented Voucher / <points unit> / No Reward choice per side. Edit Limits (sm), the yearly cap and check chips. Each saves in place, with the toast "Referral rules saved; they apply to invites sent from now" and Undo. This retires the one-page form, and an old link to it lands on the view. | P/referral-rules.html:14-18,50-54,71,88,99,126-127 | js/pages/Referrals/Rules.vue:61-62,142-143; js/pages/Referrals/Edit.vue; routes/web.php:147-148 | existing data: `ReferralRulesController::update` (:56) split into per-section saves with undo; /referrals/rules/edit redirects to /referrals/rules | L |

loyalty-referrals-content.md · ## All Referrals (`all-referrals.html` → `js/pages/Referrals/Index.vue`, /referrals/all)
| LR-23 | The page has no period picker. v1.1 filters the rows by the chosen dates, where ours offers a Joined dates filter in the column. | P/all-referrals.html:11,38 | js/pages/Referrals/Index.vue:53 | UI only (`ReferralListQuery` already takes from/to, :79-83) | S |

loyalty-referrals-content.md · ## All Referrals (`all-referrals.html` → `js/pages/Referrals/Index.vue`, /referrals/all)
| LR-24 | The default sort should be First Order Value, descending, with every column sortable. Ours sorts only by Joined. | P/all-referrals.html:37,44 | js/pages/Referrals/Index.vue:65,149; app/Customer/Referrals/ReferralListQuery.php:100 | existing data: server-side sort on each column in `ReferralListQuery` | M |

## Reopened

- **Related Reward Pages (LR-15).** provisional.md (Loyalty Rules) left "Birthday treat, Complete your profile" out as "Campaigns pending". Automations with the Birthday and ProfileCompleted triggers and the profile offer now exist, so the rows have somewhere to point.
- **Referral Rules editing (LR-19, LR-22).** followon-inventory.md:257 marked "`referral-rules.html:17,126` retires the one-page form for per-section dialogs" as out of scope for the follow-on. That was a scoping call, not a user decision, and v1.1's Settings Rules (S1 to S5, S7, S11, S14) now apply it to every settings page.


## Tests

Pest for each new save (dialog endpoints, the switch, Undo); `specs/journeys/{loyalty,referrals,rewards,content}.spec.ts`; the sweeps.
