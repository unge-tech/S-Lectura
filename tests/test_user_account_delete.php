<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/user_accounts.php';

$pdo = get_db_connection();
$prodiId = (int)$pdo->query("SELECT id FROM program_studi ORDER BY id LIMIT 1")->fetchColumn();
if ($prodiId <= 0) {
    fwrite(STDERR, "[FAIL] No program study is available for the test account.\n");
    exit(1);
}

$email = 'test.delete.' . bin2hex(random_bytes(6)) . '@example.test';
$userId = 0;

try {
    $stmtUser = $pdo->prepare(
        "INSERT INTO users (nama, email, password_hash, role) VALUES ('Deletion Test Lecturer', :email, 'test-hash', 'dosen')"
    );
    $stmtUser->execute([':email' => $email]);
    $userId = (int)$pdo->lastInsertId();

    $stmtLecturer = $pdo->prepare(
        "INSERT INTO dosen (user_id, id_prodi, bidang_keahlian) VALUES (:user_id, :prodi_id, 'Test')"
    );
    $stmtLecturer->execute([':user_id' => $userId, ':prodi_id' => $prodiId]);

    try {
        delete_user_account($pdo, $userId, $userId);
        throw new RuntimeException('Deleting the current account was not rejected.');
    } catch (DomainException $exception) {
        if ($exception->getMessage() !== 'Anda tidak dapat menghapus akun yang sedang digunakan.') {
            throw $exception;
        }
    }

    $deletedAccount = delete_user_account($pdo, $userId, 0);
    if ($deletedAccount['nama'] !== 'Deletion Test Lecturer' || $deletedAccount['role'] !== 'dosen') {
        throw new RuntimeException('The deleted account details were not returned correctly.');
    }

    $stmtRemaining = $pdo->prepare('SELECT COUNT(*) FROM users WHERE id = :id');
    $stmtRemaining->execute([':id' => $userId]);
    $stmtLecturerRemaining = $pdo->prepare('SELECT COUNT(*) FROM dosen WHERE user_id = :id');
    $stmtLecturerRemaining->execute([':id' => $userId]);
    if ((int)$stmtRemaining->fetchColumn() !== 0 || (int)$stmtLecturerRemaining->fetchColumn() !== 0) {
        throw new RuntimeException('Deleting the account did not cascade to its lecturer profile.');
    }

    $activeAdminCount = (int)$pdo->query(
        "SELECT COUNT(*) FROM users WHERE role = 'admin' AND aktif = 1"
    )->fetchColumn();
    if ($activeAdminCount === 1) {
        $activeAdminId = (int)$pdo->query(
            "SELECT id FROM users WHERE role = 'admin' AND aktif = 1 ORDER BY id LIMIT 1"
        )->fetchColumn();
        try {
            delete_user_account($pdo, $activeAdminId, 0);
            throw new RuntimeException('Deleting the last active administrator was not rejected.');
        } catch (DomainException $exception) {
            if ($exception->getMessage() !== 'Akun administrator aktif terakhir tidak dapat dihapus.') {
                throw $exception;
            }
        }
    }

    echo "[PASS] Account deletion blocks self-removal and last-admin removal, and cascades to lecturer profiles.\n";
} catch (Throwable $exception) {
    fwrite(STDERR, "[FAIL] Account deletion test failed: " . $exception->getMessage() . "\n");
    exit(1);
} finally {
    if ($userId > 0) {
        $stmtCleanup = $pdo->prepare('DELETE FROM users WHERE id = :id');
        $stmtCleanup->execute([':id' => $userId]);
    }
}
