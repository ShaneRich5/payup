<?php

namespace App;

/**
 * How one item's total is divided between the people assigned it. Whatever
 * the mode, the result is stored as resolved cents per person — the mode only
 * decides how those cents are worked out. See docs/split-math.md.
 */
enum BillItemSplitMode: string
{
    /** Equal shares, the one-tap default. */
    case Even = 'even';

    /** Integer weights: "Alex had two of the three slices". */
    case Shares = 'shares';

    /** Exact amounts typed by the owner; any shortfall stays the owner's. */
    case Amounts = 'amounts';
}
