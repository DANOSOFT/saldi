<?php
// 20261211 CDX/ASR Name the per-ledger package rollout states used by signup, runtime and the operator panel.

/** Values of master regnskab_entitlements.enforcement; only website signup opts a new ledger into observation. */
final class EntitlementMode
{
	/** Dansk: Hidtidig adgang | English: Existing access; excluded from the package rollout. */
	public const LEGACY = 'legacy';
	/** Dansk: Logtilstand | English: Observe; package checks log without restricting access. */
	public const OBSERVE = 'observe';
	/** Dansk: Pakkebegrænsninger aktive | English: Enforce; implemented package checks are active. */
	public const ENFORCE = 'enforce';
	/** Version of the one-time rollout migration, independent of catalogue revisions. */
	public const ROLLOUT_REVISION = '1';
}
