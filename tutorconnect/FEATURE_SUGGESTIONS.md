# Feature Suggestions & Future Work

Planned future enhancements collected from `docs/proposal.md` and `AI_LOG.md`:

1. **Real NID Verification:** Integrate with a licensed national ID verification provider rather than manual ID-card review.
2. **Real SMS Gateway:** Replace the simulated OTP log driver (`storage/logs/otp.log`) with a production Bangladesh SMS provider for phone verification.
3. **Face Match & Liveness Check:** Automated selfie-to-ID comparison and liveness detection during tutor onboarding.
4. **Interactive Map Pins with Radius:** Geospatial map picker and distance-radius filtering alongside the Division → District → Area hierarchy.
5. **Production Payment Gateway:** Replace simulated card/bKash/Rocket/Upay checkout flows with live SSLCommerz / bKash / Nagad merchant APIs and webhook verification.
