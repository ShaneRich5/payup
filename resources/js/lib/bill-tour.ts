/** One stop on the tour: the element marked `data-tour="{target}"`. */
export type TourStep = {
    target: string;
    title: string;
    description: string;
};

const taxAndTip: TourStep = {
    target: 'tax-tip',
    title: "Don't forget tax and tip",
    description: "They're shared out in proportion to what each person had.",
};

const save: TourStep = {
    target: 'save',
    title: 'Save when the total matches',
    description:
        'Compare it with the receipt first. You can still edit the bill until you send requests.',
};

const send: TourStep = {
    target: 'send',
    title: 'Send the requests',
    description:
        "This makes a link for each person with what they owe, tax and tip included. Payup won't send them, so copy each one into your chat. The bill locks once requests are out.",
};

/**
 * The first-bill walkthrough, cut into short tours that each belong to one
 * moment: scan a receipt, fix the items, assign them, send the requests. Steps
 * whose element isn't on the page are left out when a tour runs.
 */
export const billTours = {
    scan: [
        {
            target: 'scan',
            title: 'Start with the receipt',
            description:
                'Add a photo, then tap Scan it. The items, tax and tip fill in below for you to check.',
        },
    ],
    manual: [
        {
            target: 'scan',
            title: 'Skip the typing',
            description:
                'Got the receipt? Scan it here and the items, tax and tip fill themselves in.',
        },
        {
            target: 'items',
            title: 'Or type what was ordered',
            description:
                'One line per dish, with its quantity and price. Extras and discounts go under the dish they belong to.',
        },
        taxAndTip,
        save,
    ],
    review: [
        {
            target: 'items',
            title: 'Fix anything misread',
            description:
                'Tap a name, quantity or price to change it. Check the prices first.',
        },
        taxAndTip,
        save,
    ],
    bill: [
        {
            target: 'people',
            title: 'Add who was there',
            description:
                'Add everyone splitting this bill, including yourself if you shared something.',
        },
        {
            target: 'assign',
            title: 'Then assign the items',
            description:
                "Once people are on the bill, tap here to pick who had what. You'll come back to this page to send the requests.",
        },
        send,
    ],
    assign: [
        {
            target: 'person',
            title: 'Pick a person',
            description:
                "You're choosing items for whoever is outlined. Their running total is under their name.",
        },
        {
            target: 'item',
            title: 'Tap what they had',
            description:
                'If two people shared it, assign it to both and it splits evenly.',
        },
        {
            target: 'uneven',
            title: 'Not an even split?',
            description: 'Divide an item by shares or exact amounts here.',
        },
        {
            target: 'unclaimed',
            title: "Watch what's left",
            description:
                "Anything unclaimed is yours to cover. Tap Done when you're finished, then send the requests from the bill.",
        },
    ],
    send: [send],
} satisfies Record<string, TourStep[]>;

export type BillTour = keyof typeof billTours;

export const allBillTours = Object.keys(billTours) as BillTour[];
