<?php

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/helpers.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/user_accounts.php';

require_role(['admin', 'admin_jurusan']);

$pdo = get_db_connection();
$currentUser = current_user();
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_token($_POST['csrf_token'] ?? '')) {
        set_flash('danger', 'Token CSRF tidak valid. Muat ulang halaman dan coba lagi.');
        redirect(BASE_URL . '/admin/akun.php');
    }

    if (($_POST['action'] ?? '') !== 'delete') {
        $errors[] = 'Aksi tidak dikenali.';
    } else {
        try {
            $deleted = delete_user_account($pdo, (int)($_POST['id'] ?? 0), (int)$currentUser['id']);
            set_flash('success', 'Akun ' . $deleted['nama'] . ' berhasil dihapus permanen beserta data terkait.');
            redirect(BASE_URL . '/admin/akun.php');
        } catch (DomainException $exception) {
            $errors[] = $exception->getMessage();
        } catch (PDOException $exception) {
            error_log('Account deletion failed for user ' . (int)($_POST['id'] ?? 0) . ': ' . $exception->getMessage());
            $errors[] = 'Akun tidak dapat dihapus karena database menolak perubahan. Data terkait tetap dipertahankan.';
        }
    }
}

$search = trim($_GET['q'] ?? '');
$roleFilter = (string)($_GET['role'] ?? 'semua');
$validRoles = ['admin', 'admin_jurusan', 'dosen', 'mahasiswa'];
if ($roleFilter !== 'semua' && !in_array($roleFilter, $validRoles, true)) {
    $roleFilter = 'semua';
}
$statusFilter = (string)($_GET['status'] ?? 'semua');
if (!in_array($statusFilter, ['aktif', 'nonaktif', 'semua'], true)) {
    $statusFilter = 'semua';
}

$sql = "SELECT u.id, u.nama, u.email, u.role, u.aktif, u.created_at,
               COALESCE(m.npm, d.nidn_nip, '-') AS identitas,
               CASE
                   WHEN u.role = 'admin' THEN 'Seluruh kampus'
                   WHEN u.role = 'admin_jurusan' THEN COALESCE(ja.nama_jurusan, 'Belum ditentukan')
                   WHEN u.role = 'dosen' THEN COALESCE(CONCAT(pd.nama_prodi, ' - ', jd.nama_jurusan), 'Belum ditentukan')
                   WHEN u.role = 'mahasiswa' THEN COALESCE(CONCAT(pm.nama_prodi, ' - ', jm.nama_jurusan), 'Belum ditentukan')
                   ELSE '-'
               END AS cakupan,
               (SELECT COUNT(*) FROM jadwal_mengajar jm2
                JOIN dosen d2 ON d2.id = jm2.id_dosen WHERE d2.user_id = u.id) AS jumlah_jadwal,
               (SELECT COUNT(*) FROM slot_konsultasi sk
                JOIN dosen d3 ON d3.id = sk.id_dosen WHERE d3.user_id = u.id) AS jumlah_slot,
               (SELECT COUNT(*) FROM permintaan_pertemuan pp
                JOIN mahasiswa m2 ON m2.id = pp.id_mahasiswa WHERE m2.user_id = u.id)
               + (SELECT COUNT(*) FROM permintaan_pertemuan pp
                  JOIN dosen d4 ON d4.id = pp.id_dosen WHERE d4.user_id = u.id) AS jumlah_pertemuan
        FROM users u
        LEFT JOIN mahasiswa m ON m.user_id = u.id
        LEFT JOIN program_studi pm ON pm.id = m.id_prodi
        LEFT JOIN jurusan jm ON jm.id = pm.id_jurusan
        LEFT JOIN dosen d ON d.user_id = u.id
        LEFT JOIN program_studi pd ON pd.id = d.id_prodi
        LEFT JOIN jurusan jd ON jd.id = pd.id_jurusan
        LEFT JOIN admin_jurusan aj ON aj.user_id = u.id
        LEFT JOIN jurusan ja ON ja.id = aj.id_jurusan
        WHERE 1 = 1";
$params = [];

if ($roleFilter !== 'semua') {
    $sql .= ' AND u.role = :role';
    $params[':role'] = $roleFilter;
}
if ($statusFilter !== 'semua') {
    $sql .= ' AND u.aktif = :aktif';
    $params[':aktif'] = $statusFilter === 'aktif' ? 1 : 0;
}
if ($search !== '') {
    $sql .= " AND (u.nama LIKE :nama OR u.email LIKE :email OR m.npm LIKE :npm
              OR d.nidn_nip LIKE :nidn OR ja.nama_jurusan LIKE :jurusan_admin
              OR jd.nama_jurusan LIKE :jurusan_dosen OR jm.nama_jurusan LIKE :jurusan_mahasiswa)";
    $pattern = '%' . $search . '%';
    $params += [
        ':nama' => $pattern,
        ':email' => $pattern,
        ':npm' => $pattern,
        ':nidn' => $pattern,
        ':jurusan_admin' => $pattern,
        ':jurusan_dosen' => $pattern,
        ':jurusan_mahasiswa' => $pattern,
    ];
}
$sql .= " ORDER BY FIELD(u.role, 'admin', 'admin_jurusan', 'dosen', 'mahasiswa'), u.nama";
$stmtAccounts = $pdo->prepare($sql);
$stmtAccounts->execute($params);
$accounts = $stmtAccounts->fetchAll();

$roleLabels = [
    'admin' => 'Administrator',
    'admin_jurusan' => 'Admin Jurusan',
    'dosen' => 'Dosen',
    'mahasiswa' => 'Mahasiswa',
];
$page_title = 'Kelola Semua Akun';
$active_page = 'accounts';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="mb-4">
    <h3 class="fw-bold mb-1"><i class="bi bi-person-x me-2 text-danger"></i>Kelola Semua Akun</h3>
    <p class="text-secondary mb-0">Administrator dan admin jurusan dapat mencari akun lintas peran dan jurusan.</p>
</div>

<div class="alert alert-danger" role="alert">
    <strong>Penghapusan permanen.</strong> Profil, jadwal, slot, notifikasi, dan riwayat pertemuan yang terkait akan ikut terhapus dan tidak dapat dipulihkan. Akun administrator aktif terakhir dan akun yang sedang digunakan tidak dapat dihapus.
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <strong>Permintaan belum berhasil:</strong>
        <ul class="mb-0 mt-2"><?php foreach ($errors as $error): ?><li><?= e($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<form method="GET" class="card card-custom border-0 shadow-sm mb-4">
    <div class="card-body row g-3 align-items-end">
        <div class="col-md-5">
            <label class="form-label" for="accountSearch">Cari akun</label>
            <input id="accountSearch" class="form-control" type="search" name="q" value="<?= e($search) ?>" placeholder="Nama, email, NPM/NIDN, atau jurusan">
        </div>
        <div class="col-md-3">
            <label class="form-label" for="accountRole">Peran</label>
            <select id="accountRole" class="form-select" name="role">
                <option value="semua" <?= $roleFilter === 'semua' ? 'selected' : '' ?>>Semua peran</option>
                <?php foreach ($roleLabels as $role => $label): ?>
                    <option value="<?= e($role) ?>" <?= $roleFilter === $role ? 'selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="accountStatus">Status</label>
            <select id="accountStatus" class="form-select" name="status">
                <option value="semua" <?= $statusFilter === 'semua' ? 'selected' : '' ?>>Semua</option>
                <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
                <option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
            </select>
        </div>
        <div class="col-md-2 d-flex gap-2">
            <button class="btn btn-polinela flex-grow-1" type="submit"><i class="bi bi-search me-1"></i>Cari</button>
            <a class="btn btn-outline-secondary" href="<?= BASE_URL ?>/admin/akun.php" aria-label="Reset filter"><i class="bi bi-arrow-counterclockwise"></i></a>
        </div>
    </div>
</form>

<div class="card card-custom border-0 shadow-sm">
    <div class="card-header card-header-polinela d-flex justify-content-between align-items-center">
        <span class="fw-bold"><i class="bi bi-people me-2"></i>Daftar Akun</span>
        <span class="badge bg-success"><?= count($accounts) ?> akun</span>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead class="table-light">
                <tr><th class="ps-4">Nama / Identitas</th><th>Email</th><th>Peran</th><th>Cakupan</th><th>Status</th><th>Data terkait</th><th class="text-end pe-4">Aksi</th></tr>
            </thead>
            <tbody>
            <?php if (!$accounts): ?>
                <tr><td colspan="7" class="text-center text-muted p-4">Tidak ada akun yang cocok.</td></tr>
            <?php else: foreach ($accounts as $account): ?>
                <?php
                    $relatedData = (int)$account['jumlah_jadwal'] + (int)$account['jumlah_slot'] + (int)$account['jumlah_pertemuan'];
                    $confirmation = 'Hapus permanen akun ' . $account['nama'] . ' (' . $account['email'] . ')? '
                        . 'Jadwal: ' . (int)$account['jumlah_jadwal'] . ', slot: ' . (int)$account['jumlah_slot']
                        . ', pertemuan: ' . (int)$account['jumlah_pertemuan']
                        . '. Data profil, notifikasi, dan seluruh data terkait tidak dapat dipulihkan.';
                ?>
                <tr>
                    <td class="ps-4 fw-semibold">
                        <?= e($account['nama']) ?>
                        <div class="small text-muted"><?= e($account['identitas']) ?></div>
                    </td>
                    <td><?= e($account['email']) ?></td>
                    <td><span class="badge bg-secondary"><?= e($roleLabels[$account['role']] ?? $account['role']) ?></span></td>
                    <td><?= e($account['cakupan']) ?></td>
                    <td><span class="badge <?= (int)$account['aktif'] === 1 ? 'bg-success' : 'bg-secondary' ?>"><?= (int)$account['aktif'] === 1 ? 'Aktif' : 'Nonaktif' ?></span></td>
                    <td class="small">
                        <?= (int)$account['jumlah_jadwal'] ?> jadwal,
                        <?= (int)$account['jumlah_slot'] ?> slot,
                        <?= (int)$account['jumlah_pertemuan'] ?> pertemuan
                    </td>
                    <td class="text-end pe-4 text-nowrap">
                        <?php if ((int)$account['id'] === (int)$currentUser['id']): ?>
                            <span class="badge bg-warning text-dark">Akun Anda</span>
                        <?php else: ?>
                            <form method="POST" class="d-inline">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="id" value="<?= (int)$account['id'] ?>">
                                <button class="btn btn-sm btn-outline-danger" type="submit" data-confirm="<?= e($confirmation) ?>" title="Hapus akun permanen">
                                    <i class="bi bi-trash me-1"></i>Hapus
                                </button>
                            </form>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
