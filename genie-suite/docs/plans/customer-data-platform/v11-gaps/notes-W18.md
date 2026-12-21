# W18 notes
- Change: optional `minWidth` on LedgerColumn (packages/ui/src/components/ledger-table/types.ts); ListTable's min-width sum uses `width ?? minWidth ?? 180`; Templates' Template column `minWidth: 220` (no width). Note stays 240.
- Test: columns.spec.ts, last case. Failed before (phone 340px; desktop off by 98), passes after.
- 390 probe (wrap 356px): Segments pinned 260 (Status col at x277 w130), Campaigns 260 (x277 w120), Vouchers 250 (x267 w120). Next header starts inside the card, so clickable; unchanged.
