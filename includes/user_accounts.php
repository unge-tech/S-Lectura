<?php

function delete_user_account(PDO $pdo, int $targetUserId, int $currentUserId): array
{
    if ($targetUserId <= 0) {
        throw new DomainException('Akun yang dipilih tidak valid.');
    }
    if ($targetUserId === $currentUserId) {
        throw new DomainException('Anda tidak dapat menghapus akun yang sedang digunakan.');
    }

    $pdo->beginTransaction();
    try {
        $activeAdmins = $pdo->query(
            "SELECT id FROM users WHERE role = 'admin' AND aktif = 1 FOR UPDATE"
        )->fetchAll(PDO::FETCH_COLUMN);

        $stmtTarget = $pdo->prepare(
            'SELECT id, nama, role, aktif FROM users WHERE id = :id FOR UPDATE'
        );
        $stmtTarget->execute([':id' => $targetUserId]);
        $target = $stmtTarget->fetch();
        if (!$target) {
            throw new DomainException('Akun tidak ditemukan atau sudah dihapus.');
        }

        if ($target['role'] === 'admin') {
            $remainingActiveAdmins = count($activeAdmins) - ((int)$target['aktif'] === 1 ? 1 : 0);
            if ($remainingActiveAdmins < 1) {
                throw new DomainException('Akun administrator aktif terakhir tidak dapat dihapus.');
            }
        }

        $stmtDelete = $pdo->prepare('DELETE FROM users WHERE id = :id');
        $stmtDelete->execute([':id' => $targetUserId]);
        if ($stmtDelete->rowCount() !== 1) {
            throw new DomainException('Akun tidak ditemukan atau sudah dihapus.');
        }

        $pdo->commit();
        return $target;
    } finally {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
    }
}
