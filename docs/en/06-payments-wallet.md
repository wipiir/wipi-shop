> This chapter comes from the full WIPI Shop (Pro) documentation. Parts that belong to add-ons you have not installed are not available in the free core.

# Payments and wallet

## Payment methods
- **Wallet**: instant deduction from the customer credit
- **Online gateway (Zarinpal)**: enter the merchant code. Turn on test mode for testing. If your prices are in Rials, set the unit to Rial.
- **Zibal, IDPay, PayPing, NextPay, Pay.ir and Vandar**: enter the merchant or API key (details in guide 14)
- **Direct bank gateways: Saman, Mellat and Parsian**: enter your merchant contract details (terminal, username, password or PIN). Your server IP must be registered with the bank. Mellat and Parsian need the PHP SOAP extension (details in guide 14)
- **Card to card**: card details are shown after the order is placed and the order stays "Awaiting confirmation" until you move it to Processing.
- **Cash on delivery**: only for carts with physical items

## Wallet
- Customers top up from their account with the online gateway (minimum and maximum are in Settings).
- Admins add or remove credit under Shop → Wallet.
- Every transaction is a ledger line with the balance after it, and one transaction can never be recorded twice.
- On an order page, "Refund to wallet" returns the amount.

## Coupons
Under Shop → Coupons: percentage or fixed amount, minimum cart, usage limit and expiry date.
