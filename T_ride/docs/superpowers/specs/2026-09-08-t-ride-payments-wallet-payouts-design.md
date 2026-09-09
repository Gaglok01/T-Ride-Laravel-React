# T-Ride Payments, Wallet & Driver Payouts — Design Specification

Date: 2026-09-08
Status: Approved Design
Initial Market: United States
Currency: USD

## 1. Objective

Build a production-grade T-Ride payment, wallet, settlement, and driver
cash-out system using real Stripe APIs.

The system must:

- collect real electronic payments from riders;
- preserve Cash as an Admin-controlled payment option;
- calculate T-Ride commission using existing PlatformCommissionSetting;
- create driver earnings only from valid settlements;
- allow drivers to accumulate earnings without completing Stripe onboarding;
- require Stripe Connect onboarding only before the first Cash Out;
- support Instant Cash Out with a default configurable $1.25 fee;
- provide standard payout as a fallback;
- correctly account for Cash rides;
- handle refunds, disputes, chargebacks and negative balances;
- prevent duplicate payments, credits and payouts;
- provide complete Admin visibility and controls;
- provide a reusable payment foundation for Rental later.

## 2. Stripe Architecture

T-Ride V1 will use:

- Stripe;
- Stripe Connect Express;
- Separate Charges and Transfers;
- USD;
- United States connected accounts.

T-Ride receives the electronic customer payment on the platform side.

Driver earnings are calculated by T-Ride after successful settlement.

Stripe Connect onboarding is NOT required for a driver to begin driving.
It becomes required when the driver attempts the first Cash Out.

T-Ride must not store raw bank account or debit card details handled by Stripe.

## 3. Financial Source of Truth

The financial ledger is the source of truth.

users.wallet_balance may temporarily remain as a compatibility/materialized
balance, but financial correctness must not depend solely on that column.

Every financial movement must be traceable and idempotent.

Examples include:

- customer payment;
- driver earning;
- T-Ride commission;
- cash commission due;
- debt recovery;
- cash-out reservation;
- cash-out fee;
- completed payout;
- failed payout reversal;
- refund adjustment;
- dispute adjustment;
- chargeback adjustment.

Financial history is append-only. Historical ledger entries are not deleted
or silently rewritten to represent refunds or corrections.

## 4. Card Payment Flow

Card payments must use real Stripe PaymentIntents.

For Ride Card payments, T-Ride uses authorization followed by capture:

- before the ride begins, the backend creates a PaymentIntent using the
  authoritative estimated fare and requests authorization without final capture;
- a successful authorization permits the ride payment flow to proceed;
- ride completion by itself MUST NOT mark the electronic payment paid;
- when the ride is completed, the backend calculates the authoritative final fare;
- T-Ride captures the authorized PaymentIntent for the final amount permitted by
  the provider/payment state;
- only authoritative Stripe confirmation of successful capture settles the
  electronic ride payment and permits creation of the driver earning;
- authorization/capture failures must remain recoverable payment states and must
  not create a false driver earning.

Expected lifecycle:

Authoritative estimated fare
→ Stripe PaymentIntent authorization
→ ride performed
→ authoritative final fare
→ Stripe capture
→ Stripe confirmation/webhook
→ PaymentTransaction succeeded
→ ride payment settled
→ driver share calculated
→ driver earning becomes available
→ Cash Out eligible

The backend is authoritative for fare amount, currency, ride identity,
commission and settlement.

The mobile client cannot declare a payment successful.

## 5. Wallet Payment Flow

For Wallet payments:

- backend validates the rider's available wallet funds;
- backend determines the authoritative fare;
- rider wallet is debited atomically;
- payment settlement is recorded;
- commission is calculated;
- driver earning is created.

A failed wallet debit must not produce a driver earning.

## 6. Cash Payment Flow

Cash remains supported for testing/operations but is controlled by an
Admin server-side setting.

Default setting concept:

cash_payment_enabled

When disabled, backend Ride, Delivery and Courier endpoints reject Cash even
if an older mobile application submits payment_method=Cash.

For a Cash ride:

- rider pays driver directly;
- driver MUST NOT receive an electronic driver-earning credit for money
  already collected in cash;
- T-Ride commission is calculated using PlatformCommissionSetting;
- T-Ride commission is deducted from the driver's electronic wallet;
- insufficient balance creates commission debt/negative balance;
- future electronic earnings automatically recover that debt.

## 7. Commission

PlatformCommissionSetting remains the authoritative commission configuration.

No second fixed commission system will be introduced.

At settlement time the system records the applicable commission/share so
historical transactions remain explainable even if Admin changes the
commission percentage later.

## 8. Driver Earnings States

Driver earnings must distinguish at least:

- pending;
- available;
- reserved;
- paid_out.

A completed ride and successful eligible payment can make the earning
available without requiring Stripe Connect onboarding.

Connect onboarding affects withdrawal capability, not earning capability.

## 9. Stripe Connect Driver State

Driver payout integration must track at least:

- stripe_connect_account_id;
- connect_status;
- charges_enabled;
- payouts_enabled;
- details_submitted.

Connect status:

- not_started;
- pending;
- active;
- restricted;
- disabled.

No raw Stripe bank account/debit card information is stored by T-Ride.

## 10. First Cash Out Onboarding

When the driver first requests Cash Out:

If Connect is not active:
→ start Stripe Connect Express onboarding
→ Stripe performs required identity/KYC and payout setup
→ return driver to T-Ride
→ refresh Connect status
→ enable Cash Out when eligible.

Abandoned or failed onboarding does not remove driver earnings.

## 11. Cash Out

Two payout experiences are supported.

### Instant Cash Out

- enabled/disabled by Admin;
- default fee: $1.25;
- fee configurable by Admin;
- available whenever both T-Ride and Stripe eligibility permit;
- multiple cash-outs per day may be supported subject to platform/provider
  limits and risk controls.

### Standard Payout

- available as fallback;
- enabled/disabled by Admin;
- scheduled daily by default;
- payout frequency is configurable by Admin so operations may change the
  schedule without a code deployment;
- the driver is charged $0.00 by T-Ride for a standard payout;
- applicable Stripe/provider costs are recorded as T-Ride costs and are not
  deducted from the driver's requested standard payout amount;
- uses the provider-supported standard payout path.

T-Ride must not promise an instant payout when Stripe or the destination
financial institution does not support it.

## 12. Cash Out Atomicity

A Cash Out must never simply subtract money and hope the external payout
succeeds.

Lifecycle:

available
→ reserved
→ requested
→ processing
→ completed

On external payout failure:

processing
→ failed
→ reserved amount released
→ available again

Database transactions, locking and idempotency must prevent two simultaneous
requests from withdrawing the same balance.

## 13. Instant Cash Out Fee

Default:

$1.25 USD

Admin may modify the fee.

Example:

Available balance: $100.00
Cash Out requested: $100.00
Instant fee: $1.25
Driver receives: $98.75

The fee itself must have an explicit ledger entry.

## 14. Refunds, Disputes and Chargebacks

Corrections are represented by new ledger entries.

If sufficient available driver funds exist, the adjustment reduces the
available balance.

If funds have already been withdrawn, the adjustment may create a negative
driver balance.

Future earnings automatically recover outstanding debt before becoming
withdrawable.

The ledger must retain the original earning and the subsequent adjustment.

## 15. Stripe Webhooks

A dedicated Stripe webhook endpoint will be introduced.

Requirements:

- verify Stripe webhook signatures using the configured webhook secret;
- persist Stripe event ID;
- process each event idempotently;
- duplicate event delivery must return successfully without duplicating
  financial effects;
- financial state transitions must occur server-side.

Relevant event categories will include payment success/failure, refunds,
disputes, Connect account changes and payout/transfer lifecycle events as
required by the final implementation plan.

Webhook processing must tolerate retries and out-of-order delivery.

## 16. Payment Transactions

The existing payment_transactions concept will be extended rather than
unnecessarily replaced.

It must be able to trace:

- internal transaction/reference;
- user;
- ride/order reference;
- payment provider;
- amount;
- currency;
- payment method;
- Stripe PaymentIntent/Charge identifiers where applicable;
- payment state;
- refund/dispute relationship;
- provider metadata required for reconciliation;
- idempotency information;
- processed timestamps.

Client-supplied amounts are never authoritative for ride settlement.

## 17. Wallet Ledger

WalletTransaction will evolve into the financial ledger or be complemented
by a dedicated ledger structure if migration constraints require it.

Required transaction categories include:

- ride_earning;
- wallet_deposit;
- wallet_payment;
- cash_commission_due;
- debt_recovery;
- cashout_reserved;
- cashout_completed;
- cashout_failed;
- cashout_fee;
- refund_adjustment;
- chargeback_adjustment.

Each financial entry must carry enough immutable context to identify its
origin and currency.

## 18. Withdrawal / Payout Records

WithdrawalRequest will evolve into a real payout record/history.

It must support:

- driver/user;
- requested amount;
- payout fee;
- net amount;
- currency;
- payout type (instant/standard);
- Connect account reference;
- Stripe transfer/payout references where applicable;
- requested/processing/completed/failed status;
- provider failure information;
- idempotency key;
- timestamps.

Legacy storage of raw account_number/IBAN must not be used for new
Stripe Connect payouts.

## 19. Admin — Payments & Payouts

Admin will provide server-authoritative controls for:

Payment Settings:
- Cash Payments ON/OFF;
- Instant Cash Out ON/OFF;
- Instant Cash Out Fee, default $1.25;
- Standard Payout ON/OFF.

Operational visibility:
- customer payments;
- wallet payments;
- Cash rides;
- refunds;
- disputes/chargebacks;
- pending payouts;
- processing payouts;
- completed payouts;
- failed payouts.

Driver financial view:
- pending balance;
- available balance;
- reserved balance;
- debt;
- lifetime earnings;
- payout history;
- Connect status.

Sensitive provider credentials must never be exposed in Admin API responses.

## 20. Security

Required controls include:

- server-authoritative amounts;
- Stripe signature verification;
- idempotent payment/settlement/payout operations;
- database locking for balance-affecting operations;
- no raw card storage;
- no new raw bank-account storage;
- sensitive provider credentials hidden/encrypted appropriately;
- authorization checks for wallet/payment/payout endpoints;
- audit trail for Admin financial actions.

## 21. Legacy Risk Removal

The existing wallet add-money path that can directly credit a wallet without
a completed provider payment must not remain as an unrestricted production
money-creation path.

It will be disabled, removed, or redirected to the verified Stripe top-up
flow during implementation.

The existing ride-completion behavior that automatically sets
payment_status=paid must be separated from electronic payment settlement.

Existing driver earning credit logic will be moved behind the correct
settlement rules rather than being triggered solely by ride completion.

## 22. Reconciliation

T-Ride must be able to reconcile:

- internal PaymentTransaction;
- Stripe PaymentIntent/Charge;
- ride/order;
- commission;
- driver earning;
- transfer;
- payout;
- refund/dispute/chargeback.

Missing or inconsistent relationships must be observable by Admin rather
than silently corrected.

## 23. Failure Principles

External API failure must never cause unexplained money loss.

Retryable provider failures must be distinguishable from permanent failures.

No payout is marked completed before authoritative provider confirmation.

No driver earning is duplicated because a request or webhook is retried.

## 24. Rollout Strategy

Implementation will be incremental:

1. database/ledger extensions;
2. payment configuration and Admin flags;
3. Stripe webhook infrastructure;
4. real Card payment settlement;
5. Wallet settlement;
6. Cash commission settlement;
7. Stripe Connect Express onboarding;
8. Instant/standard Cash Out;
9. Admin payment and payout operations;
10. disable unsafe legacy money paths;
11. reconciliation and failure-path verification.

Existing Ride, Delivery and Courier functionality must be preserved while
the payment foundation is migrated.

## 25. Rental Reuse

Rental is intentionally not implemented in this payment project.

The payment foundation must expose reusable payment and settlement services
so Rental can later support its own authorization/capture/deposit rules
without duplicating Stripe or wallet infrastructure.

## 26. Success Criteria

The design is successful when:

- a Card ride cannot create driver earnings without a verified payment;
- a Wallet ride cannot create earnings without a successful debit;
- a Cash ride never double-credits the driver;
- Cash can be disabled from Admin and enforced by backend;
- commission uses existing service-specific configuration;
- driver can earn before Connect onboarding;
- first Cash Out triggers Connect onboarding when needed;
- Instant Cash Out uses a configurable $1.25 default fee;
- failed payouts safely restore reserved funds;
- duplicate requests/webhooks cannot duplicate money;
- refunds/chargebacks are traceable and can create recoverable debt;
- Admin can audit the complete payment-to-payout chain;
- the architecture can later be reused by Rental.
