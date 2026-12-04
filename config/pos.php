<?php

return [
    // Extra charge added to the customer's bill for the part paid by card.
    // It is stored as orders.card_fee_amount and is NOT counted in total sales.
    'card_fee_percent' => (float) env('POS_CARD_FEE_PERCENT', 3),
];
