<?php
declare(strict_types=1);

/**
 * CLI Database Diagnostics Script for Bincom Assessment (`bincomphptest`)
 * Usage: php database/diagnostics.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This diagnostic script may only be executed from the command line.');
}

require_once __DIR__ . '/../includes/bootstrap.php';

try {
    $pdo = getDbConnection();
    $diag = fetchDiagnosticsReport($pdo);

    echo "=== NaijaVote Database Diagnostics (bincomphptest) ===\n\n";

    echo "1. Table Row Counts:\n";
    foreach ($diag['table_counts'] as $tbl => $cnt) {
        printf("   - %-26s %d\n", $tbl, $cnt);
    }

    echo "\n2. Registered Parties & Storage Mapping:\n";
    foreach ($diag['registered_parties'] as $p) {
        printf("   - %-8s => %-5s (%s)\n", $p['partyid'], $p['storage_code'], $p['full_name']);
    }

    echo "\n3. Polling Unit Data Quality:\n";
    printf("   - Missing lga_id (=0/NULL):        %d\n", $diag['missing_lga_units']);
    printf("   - Zero/NULL ward_id:               %d\n", $diag['missing_ward_units']);
    printf("   - Zero/NULL uniquewardid:          %d\n", $diag['missing_uniqueward_units']);
    printf("   - Cross-LGA uniquewardid entries:  %d\n", count($diag['cross_lga_ward_units']));
    printf("   - Located PUs without results:     %d\n", $diag['named_pus_without_results']);

    echo "\n4. Integrity Checks:\n";
    printf("   - Orphaned PU result rows:         %d\n", count($diag['orphaned_pu_results']));
    printf("   - Orphaned agentname rows:         %d\n", count($diag['orphaned_agents']));
    printf("   - Multi-batch PU party duplicates: %d\n", count($diag['duplicate_batches']));
    printf("   - LGAs without polling units:      %d\n", count($diag['lgas_without_pus']));
    printf("   - LGAs with ward_id = 0 wards:     %d\n", count($diag['zero_ward_id_lgas']));

    echo "\nDiagnostics complete.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Diagnostic failure: ' . $e->getMessage() . "\n");
    exit(1);
}
