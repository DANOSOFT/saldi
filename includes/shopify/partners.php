<?php
//                ___   _   _   ___  _     ___  _ _
//               / __| / \ | | |   \| |   |   \| / /
//               \__ \/ _ \| |_| |) | | _ | |) |  <
//               |___/_/ \_|___|___/|_||_||___/|_\_\
//
// --- includes/shopify/partners.php --- ver 5.1.1 --- 2026.12.04
// LICENSE
//
// This program is free software. You can redistribute it and / or
// modify it under the terms of the GNU General Public License (GPL)
// which is published by The Free Software Foundation; either in version 2
// of this license or later version of your choice.
// However, respect the following:
//
// It is forbidden to use this program in competition with Saldi.DK ApS
// or other proprietor of the program without prior written agreement.
//
// The program is published with the hope that it will be beneficial,
// but WITHOUT ANY KIND OF CLAIM OR WARRANTY. See
// GNU General Public License for more details.
//
// Copyright (c) 2026 Danosoft ApS
// ----------------------------------------------------------------------
// The names outside parties own: note attributes, tags and metafields that DTAILS' and
// EasyRoutes' rules read or write on the shop. When one of them renames a field, a tag or an
// attribute, only this file and tests/shopify/PartnersTest.php change, never the services.
// Saldi's own names (flags namespaces, note markers, UI texts) and Shopify's API names stay
// in the services.
//
// 20261204 CL/LH SD-732: created: the outside names move here from the services, unchanged.

/**
 * EasyRoutes (DTAILS runs it on the shop): the order's note attribute it writes the route's date in (YYYY-MM-DD),
 * confirmed by DTAILS 2026-11-25 (SD-744). Delivery Date is the wished date (SHOPIFY_STORE_ORDER_ATTR_DATE) and never the route's.
 */
const SHOPIFY_EASYROUTES_DATE_ATTRIBUTE = 'Tildelt dato';

/**
 * DTAILS: a store order's delivery note attributes, confirmed by DTAILS 2026-11-18 (SD-804). Leveringsmaade is the
 * delivery choice's name; the type (afhentning or levering) keeps their rule working when a choice is renamed.
 */
const SHOPIFY_STORE_ORDER_ATTR_METHOD = 'Leveringsmaade';
const SHOPIFY_STORE_ORDER_ATTR_TYPE = 'Leveringstype';
/** statusIn.php reads the type to tell a pickup's own date from an EasyRoutes date. */
const SHOPIFY_STATUS_DELIVERY_TYPE_ATTRIBUTE = SHOPIFY_STORE_ORDER_ATTR_TYPE;
/** Leveringstype's value per Saldi delivery type (pos_leveringsvalg.type); taget_med sends no attributes. */
const SHOPIFY_STORE_ORDER_TYPE_VALUES = array('afhentning' => 'afhentning', 'levering' => 'levering');
/** The customer's wished date (K36). */
const SHOPIFY_STORE_ORDER_ATTR_DATE = 'Delivery Date';

/** Kravspec order tags, which DTAILS' flows and HML's staff act on. A store order Saldi exported (WP13) carries the echo marks; such an order is never imported (K37, K38). */
const SHOPIFY_ECHO_SOURCE = 'saldi-pos';
const SHOPIFY_ECHO_TAG = 'saldi-butik';
/** Tag of an order invoiced with a line short everywhere (plan P:215). */
const SHOPIFY_TAG_SHORTAGE = 'saldi-mangler-lager';
/** Tag of an order with a set drawn from more than one lager. */
const SHOPIFY_TAG_SPLIT_SET = 'saldi-saet-delt';
/** Tag Saldi adds once its write-back of the order is done (SD-760: after the move). */
const SHOPIFY_TAG_PROCESSED = 'saldi-behandlet';

/**
 * DTAILS: the metafield namespace. The saldi.* definitions are DTAILS' to create; until they exist the
 * values are written but have no display on the Shopify side.
 */
const SHOPIFY_METAFIELD_NAMESPACE = 'saldi';
/** Order metafields, on web and store orders. */
const SHOPIFY_METAFIELD_ORDRE_NR = 'ordre_nr';
const SHOPIFY_METAFIELD_FAKTURA_NR = 'faktura_nr';
const SHOPIFY_METAFIELD_FAKTURA_LINK = 'faktura_link';
/** Order metafield: a split set's distribution over lagre, so DTAILS' rules read it as data (K55). */
const SHOPIFY_METAFIELD_SET_DISTRIBUTION = 'saet_fordeling';
/** Variant metafields. udstillet: the locations the item stands at (doc/shopify/interface-sheet.md). */
const SHOPIFY_METAFIELD_DISPLAY = 'udstillet';
const SHOPIFY_METAFIELD_RETAIL_PRICE = 'retail_price';
const SHOPIFY_METAFIELD_VAT_RATE = 'vat_rate';
