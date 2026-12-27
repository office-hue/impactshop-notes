<?php
/**
 * Plugin Name: Sharity Shopping Merchant Offers
 * Description: Publishes the approved, read-only merchant offers snapshot.
 */

defined('ABSPATH') || (PHP_SAPI === 'cli' && defined('SHARITY_MERCHANT_OFFERS_OPERATOR')) || exit;

const SHARITY_SHOPPING_MERCHANT_OFFERS_OPTION = 'sharity_shopping_merchant_offers_snapshot_v1';

if (defined('ABSPATH')) {
    add_action('rest_api_init', static function (): void {
        register_rest_route('sharity/v1', '/shopping/merchant-offers', [
            'methods' => 'GET',
            'permission_callback' => '__return_true',
            'callback' => 'sharity_shopping_merchant_offers_response',
        ]);
    });
}

function sharity_shopping_merchant_offers_response(): WP_REST_Response
{
    try {
        $snapshot = get_option(SHARITY_SHOPPING_MERCHANT_OFFERS_OPTION, null);
    } catch (Throwable $failure) {
        $snapshot = null;
    }
    $response = new WP_REST_Response(sharity_shopping_merchant_offers_public_projection($snapshot, time()), 200);
    $response->header('Cache-Control', 'private, no-store');
    return $response;
}

function sharity_shopping_merchant_offers_date(mixed $value): ?int
{
    if (!is_string($value) || !preg_match('/\A[0-9]{4}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}Z\z/', $value)) {
        return null;
    }
    $time = strtotime($value);
    return $time !== false && gmdate('Y-m-d\TH:i:s\Z', $time) === $value ? $time : null;
}

function sharity_shopping_merchant_offers_text(mixed $value, int $maxBytes): bool
{
    return is_string($value) && $value !== '' && strlen($value) <= $maxBytes
        && preg_match('~\A[^\p{C}\p{Zl}\p{Zp}<>]+\z~u', $value) === 1
        && preg_match('~(?:\b[a-z][a-z0-9+.-]*://|\bwww\.)~i', $value) === 0;
}

function sharity_shopping_merchant_offers_key(mixed $value): bool
{
    return is_string($value) && preg_match('/\A[A-Za-z0-9][A-Za-z0-9._:-]{0,127}\z/', $value) === 1;
}

function sharity_shopping_merchant_offers_source_valid(mixed $url, mixed $host): bool
{
    if (!is_string($host) || strlen($host) > 253
        || !preg_match('/\A(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{0,61}[a-z0-9]\z/', $host)
        || preg_match('/\.(?:localhost|local|internal|onion)\z/', $host)
        || !is_string($url) || strlen($url) > 1024 || !str_starts_with($url, 'https://')
        || strpbrk($url, "?#\\") !== false || preg_match('/%(?:0[0-9a-f]|1[0-9a-f]|5c|7f)/i', $url)
        || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return false;
    }
    $parts = parse_url($url);
    return is_array($parts) && ($parts['host'] ?? null) === $host
        && !isset($parts['port']) && !isset($parts['user']) && !isset($parts['pass']);
}

/** The operator binds these exact URLs to the signed merchant registry before replacing the snapshot. */
function sharity_shopping_merchant_offers_approvals(array $sources): ?array
{
    $approved = [];
    $hostOwners = [];
    foreach ($sources as $source) {
        if (!is_array($source) || !sharity_shopping_merchant_offers_key($source['merchantKey'] ?? null)
            || !sharity_shopping_merchant_offers_text($source['merchantName'] ?? null, 160)
            || !sharity_shopping_merchant_offers_source_valid($source['sourceUrl'] ?? null, $source['merchantHost'] ?? null)) {
            return null;
        }
        $key = $source['merchantKey'];
        $identity = ['name' => $source['merchantName'], 'host' => $source['merchantHost']];
        $host = $identity['host'];
        if ((isset($approved[$key]) && $approved[$key]['identity'] !== $identity)
            || (isset($hostOwners[$host]) && $hostOwners[$host] !== $key)) {
            return null;
        }
        $hostOwners[$host] = $key;
        $approved[$key]['identity'] = $identity;
        $approved[$key]['urls'][$source['sourceUrl']] = true;
    }
    return $approved;
}

function sharity_shopping_merchant_offers_project(mixed $snapshot, int $now): array
{
    $unavailable = [
        'schemaVersion' => 1,
        'status' => 'unavailable',
        'checkedAt' => null,
        'validUntil' => null,
        'offers' => [],
    ];
    if (!is_array($snapshot) || ($snapshot['schemaVersion'] ?? null) !== 1 || ($snapshot['complete'] ?? null) !== true) {
        return $unavailable;
    }
    $checkedAt = sharity_shopping_merchant_offers_date($snapshot['checkedAt'] ?? null);
    $reviewExpiresAt = sharity_shopping_merchant_offers_date($snapshot['validUntil'] ?? null);
    $authorityExpiresAt = sharity_shopping_merchant_offers_date($snapshot['authorityExpiresAt'] ?? null);
    if ($reviewExpiresAt === null || $authorityExpiresAt === null) {
        return $unavailable;
    }
    $validUntil = min($reviewExpiresAt, $authorityExpiresAt);
    $sources = $snapshot['approvedSources'] ?? null;
    $offers = $snapshot['offers'] ?? null;
    if ($checkedAt === null || $checkedAt > $now || $now >= $validUntil
        || !is_array($sources) || !array_is_list($sources) || count($sources) > 50
        || !is_array($offers) || !array_is_list($offers) || count($offers) > 50) {
        return $unavailable;
    }
    $approved = sharity_shopping_merchant_offers_approvals($sources);
    if ($approved === null) {
        return $unavailable;
    }

    $active = [];
    $seen = [];
    foreach ($offers as $offer) {
        if (!is_array($offer)) {
            return $unavailable;
        }
        $id = $offer['id'] ?? null;
        $key = $offer['merchantKey'] ?? null;
        $url = $offer['sourceUrl'] ?? null;
        $kind = $offer['kind'] ?? null;
        if (!is_string($id) || !preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]{0,79}\z/', $id) || isset($seen[$id])
            || !sharity_shopping_merchant_offers_key($key)
            || !is_string($url) || !isset($approved[$key]['urls'][$url])
            || ($offer['merchantName'] ?? null) !== $approved[$key]['identity']['name']
            || !is_string($kind) || !preg_match('/\A[a-z][a-z0-9_-]{0,31}\z/', $kind)
            || !sharity_shopping_merchant_offers_text($offer['benefitText'] ?? null, 160)
            || !sharity_shopping_merchant_offers_text($offer['conditionsText'] ?? null, 600)) {
            return $unavailable;
        }
        $from = sharity_shopping_merchant_offers_date($offer['startsAt'] ?? null);
        $until = sharity_shopping_merchant_offers_date($offer['endsAt'] ?? null);
        if ($from === null || $until === null || $from >= $until) {
            return $unavailable;
        }
        $seen[$id] = true;
        if ($from <= $now && $now < $until) {
            $active[] = [
                'id' => $id,
                'merchantKey' => $key,
                'merchantName' => $approved[$key]['identity']['name'],
                'kind' => $kind,
                'benefitText' => $offer['benefitText'],
                'conditionsText' => $offer['conditionsText'],
                'startsAt' => $offer['startsAt'],
                'endsAt' => $offer['endsAt'],
                'sourceUrl' => $url,
            ];
        }
    }

    $envelope = [
        'schemaVersion' => 1,
        'status' => $active === [] ? 'none' : 'available',
        'checkedAt' => $snapshot['checkedAt'],
        'validUntil' => gmdate('Y-m-d\TH:i:s\Z', $validUntil),
        'offers' => $active,
    ];
    // The first-party consumer rejects responses above 64 KiB.
    $json = json_encode($envelope);
    return is_string($json) && strlen($json) <= 65536 ? $envelope : $unavailable;
}

function sharity_shopping_merchant_offers_editorial(mixed $offer, int $now): ?array
{
    if (!is_array($offer) || count($offer) !== 11
        || ($offer['offerId'] ?? null) !== '19150'
        || ($offer['sourceKind'] ?? null) !== 'editorial'
        || ($offer['publicationAllowed'] ?? null) !== true
        || ($offer['merchant'] ?? null) !== 'MaiUtazás'
        || ($offer['kind'] ?? null) !== 'sale'
        || !array_key_exists('code', $offer) || $offer['code'] !== null
        || ($offer['sourceUrl'] ?? null) !== 'https://www.maiutazas.hu/ajanlat/videki-kikapcsolodas-az-orseg-labanal-7'
        || !sharity_shopping_merchant_offers_text($offer['benefitText'] ?? null, 160)
        || !sharity_shopping_merchant_offers_text($offer['conditionsText'] ?? null, 600)
        || trim($offer['benefitText']) === '' || trim($offer['conditionsText']) === '') {
        return null;
    }

    $observed = sharity_shopping_merchant_offers_date($offer['observedAt'] ?? null);
    $valid = sharity_shopping_merchant_offers_date($offer['validUntil'] ?? null);
    if ($observed === null || $valid === null || $observed > $now || $now >= $valid) {
        return null;
    }

    return $offer;
}

/** The receiver can detect a missed round even when the sender is silent. */
function sharity_merchant_catalog_coverage(array $catalog, int $now): string
{
    $period = sharity_shopping_merchant_offers_date($catalog['periodEnd'] ?? null);
    if ($period === null || $period > $now || ($catalog['coverage'] ?? null) !== 'complete') {
        return 'partial';
    }
    $local = (new DateTimeImmutable('@' . $now))->setTimezone(new DateTimeZone('Europe/Budapest'));
    $due = $local->setTime(16, 0);
    if ($now < $due->getTimestamp() + 900) {
        $due = $local->setTime(9, 0);
        if ($now < $due->getTimestamp() + 900) {
            $due = $local->modify('-1 day')->setTime(16, 0);
        }
    }
    return $period >= $due->getTimestamp() ? 'complete' : 'partial';
}

function sharity_merchant_catalog_campaign(array $row): string
{
    return json_encode([$row['merchantKey'], $row['market'], $row['campaignId']], JSON_THROW_ON_ERROR);
}

function sharity_merchant_catalog_matches(array $snapshot): bool
{
    $catalog = $snapshot['catalog'] ?? null;
    if (!is_array($catalog) || ($catalog['schemaVersion'] ?? null) !== 2) { return false; }
    $digest = $catalog['legacyDigest'] ?? null;
    unset($catalog['legacyDigest']);
    $legacy = array_diff_key($snapshot, ['catalog'=>1, 'editorialOffer'=>1]);
    return is_string($digest) && hash_equals($digest, hash('sha256', serialize([$legacy, $catalog])));
}

function sharity_shopping_merchant_offers_public_projection(mixed $snapshot, int $now): array
{
    $affiliate = sharity_shopping_merchant_offers_project($snapshot, $now);
    if (is_array($snapshot) && array_key_exists('catalog', $snapshot)) {
        $catalog = $snapshot['catalog'];
        if (!sharity_merchant_catalog_matches($snapshot) || (($catalog['legacyRetained'] ?? false) !== true
            && sharity_merchant_catalog_coverage($catalog, $now) !== 'complete')) {
            $affiliate = sharity_shopping_merchant_offers_project(null, $now);
        }
    }
    if (!is_array($snapshot) || ($snapshot['schemaVersion'] ?? null) !== 1) {
        return $affiliate;
    }
    $editorial = sharity_shopping_merchant_offers_editorial($snapshot['editorialOffer'] ?? null, $now);
    if ($editorial === null) {
        return $affiliate;
    }

    $combined = $affiliate + ['editorialOffer' => $editorial];
    $json = json_encode($combined);
    return is_string($json) && strlen($json) <= 65536 ? $combined : $affiliate;
}
