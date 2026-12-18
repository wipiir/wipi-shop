# Shop modes

| Mode | Behaviour |
|---|---|
| Physical only | Every product is physical. Address fields and shipping cost are always shown. |
| Digital only | Every product is a download. Address and shipping fields are never shown. |
| Mixed | Each product has its own type. Checkout drops the fields that are not needed for the cart. |

## Smart checkout in mixed mode
- Digital-only cart: fields set to "Physical items only" (state, city, address, postal code) and the shipping cost are removed.
- Physical-only cart: fields set to "Digital items only" are removed.
- Mixed cart: all active fields are shown.

A paid digital order is completed automatically by default and the download button appears in the customer account.
