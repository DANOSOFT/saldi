# Booking opt-in regression recording

Recorded 2026-12-18 against b7168cbf4 in a fresh UUID-owned local PostgreSQL tenant and a dedicated local PHP web container. All records and account names are synthetic. No production session or customer data.

The video shows: no booking licence row and no Booking sidebar link; unchecked booking checkbox in the real admin licence form; administrator enables booking; Booking appears and opens the rental page; administrator disables it; Booking disappears and the commission seller grid still loads.

Existing PHP warnings from optional fixture tables remain visible. The test did not suppress them. The six regression assertions passed.
