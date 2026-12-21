# Range-canonical dashboard period filters

Dashboard period selection is encoded as `startDate`/`endDate` (and a compare pair) on the wire, with `period` as a grain flag that unlocks monthly marts when set to `monthly`. Additive metrics query daily marts by default and may shortcut to monthly marts only when `period=monthly`; month-defined metrics such as active members stay monthly-only until a daily mart exists. Legacy discrete params (`date`, `month`, `year`) were removed in a hard cut so PeriodPicker, Laravel, and insight jobs share one range model.
