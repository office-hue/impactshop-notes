<?php
declare(strict_types=1);

require dirname(__DIR__) . '/scripts/sharity-ngo-catalog-enroll.php';

$validate = new ReflectionMethod(SharityNgoCatalogEnrollment::class, 'assertCardHistory');
$organization = [
    'taxNumber' => '99000000199',
    'name' => 'Fiktív Kőszikla Sport Egylet',
    'slug' => 'fiktiv-koszikla-sport-egylet',
    'website_url' => 'https://koszikla.example',
];
$history = tempnam(sys_get_temp_dir(), 'ngo-history-');
$approval = tempnam(sys_get_temp_dir(), 'ngo-approval-');
if ($history === false || $approval === false) {
    throw new RuntimeException('fixture_temp_file_unavailable');
}

$checks = 0;
$run = static function (array $input, ?string $reason = null) use ($validate, $organization, &$checks): void {
    try {
        $validate->invoke(null, $input, $organization);
    } catch (RuntimeException $exception) {
        if ($exception->getMessage() !== $reason) {
            throw $exception;
        }
        ++$checks;
        return;
    }
    if ($reason !== null) {
        throw new RuntimeException("Expected rejection: $reason");
    }
    ++$checks;
};
$testFile = static function (string $path, array $value): array {
    $encoded = json_encode($value, JSON_THROW_ON_ERROR);
    if (file_put_contents($path, $encoded) !== strlen($encoded)) {
        throw new RuntimeException('fixture_write_failed');
    }
    return ['path' => $path, 'sha256' => hash('sha256', $encoded)];
};

try {
    $totals = ['cardHistory' => $testFile($history, ['slug' => $organization['slug'], 'existingTotals' => false])];
    $run($totals);
    $run(['cardHistorySource' => 'totals'] + $totals);
    $run([], 'source_snapshot_mismatch');
    $run(['cardHistorySource' => null] + $totals, 'card_history_authority_mismatch');
    $run(['cardHistorySource' => 'skip'] + $totals, 'card_history_authority_mismatch');

    $evidence = [
        'decision' => 'owner-confirmed-new',
        'approvalEvent' => '00000000-0000-4000-8000-000000000001',
        'organization' => $organization,
    ];
    $authority = static function (array $document) use ($approval, $testFile): array {
        $file = $testFile($approval, $document);
        return [
            'cardHistorySource' => 'owner-confirmed-new',
            'authorityEvidenceSha256' => $file['sha256'],
            'authorityEvidence' => $file,
        ];
    };
    $owner = $authority($evidence);
    $run($owner);
    $run($owner + $totals, 'card_history_authority_mismatch');
    $run(array_diff_key($owner, ['cardHistorySource' => true]) + $totals, 'card_history_authority_mismatch');
    $run(array_diff_key($owner, ['authorityEvidence' => true]), 'card_history_authority_mismatch');
    $run(array_diff_key($owner, ['authorityEvidenceSha256' => true]), 'card_history_authority_mismatch');
    $run(array_replace($owner, ['authorityEvidenceSha256' => str_repeat('0', 64)]), 'card_history_authority_mismatch');

    $unexpected = ['taxNumber' => '99000000299', 'name' => 'Másik szervezet',
        'slug' => 'different-ngo', 'website_url' => 'https://different.example'];
    foreach ($unexpected as $field => $value) {
        $different = $evidence;
        $different['organization'][$field] = $value;
        $run($authority($different), 'card_history_authority_mismatch');
    }
    $run($authority(array_replace($evidence, ['decision' => 'pending'])), 'card_history_authority_mismatch');
    $run($authority(array_replace($evidence, ['approvalEvent' => ''])), 'card_history_authority_mismatch');
    $run($owner, 'source_snapshot_mismatch');
    $run(['cardHistory' => $testFile($history, ['slug' => $organization['slug'], 'existingTotals' => true])],
        'card_historical_identity_not_clear');
} finally {
    unlink($approval);
    unlink($history);
}
echo "NGO enrollment authority fixture PASS ($checks checks)\n";
