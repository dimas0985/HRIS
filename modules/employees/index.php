
<?php
/**
 * Paycloud HRIS — Employee Management
 */

require_once dirname(__DIR__, 2) . '/includes/middleware/role_guard.php';
$currentUser = guard_hrd();
$pdo = get_pdo();

/*
|--------------------------------------------------------------------------
| ARCHIVE / RESTORE EMPLOYEE
|--------------------------------------------------------------------------
| Only Super Admin HRD can archive or restore employees.
| Archiving uses archived_at. Employee records are never permanently deleted.
*/

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && in_array($_POST['action'] ?? '', ['archive_employee', 'restore_employee'], true)
) {
    if ($currentUser['role'] !== 'super_admin') {
        http_response_code(403);
        exit('Akses ditolak.');
    }

    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/employees/index.php');
    }

    $employeeId = (int) ($_POST['employee_id'] ?? 0);
    $action = $_POST['action'];

    if ($employeeId <= 0) {
        flash_set('error', 'ID karyawan tidak valid.');
        redirect('modules/employees/index.php');
    }

    try {
        $pdo->beginTransaction();

        // Lock employee record.
        $lockEmployee = $pdo->prepare(
            'SELECT id, employee_code, full_name, employment_status, archived_at
             FROM employees
             WHERE id = ?
             FOR UPDATE'
        );
        $lockEmployee->execute([$employeeId]);
        $employee = $lockEmployee->fetch();

        if (!$employee) {
            throw new RuntimeException('Data karyawan tidak ditemukan.');
        }

        if ($action === 'archive_employee') {
            if ($employee['archived_at'] !== null) {
                throw new RuntimeException('Karyawan sudah diarsipkan.');
            }

            if ($employee['employment_status'] === 'Offboarding') {
                throw new RuntimeException(
                    'Karyawan masih dalam proses Offboarding. Selesaikan proses tersebut terlebih dahulu.'
                );
            }

            // Get the latest contract.
            $latestContractQuery = $pdo->prepare(
                'SELECT id, contract_type, start_date, end_date, status
                 FROM contract_histories
                 WHERE employee_id = ?
                 ORDER BY start_date DESC, id DESC
                 LIMIT 1
                 FOR UPDATE'
            );
            $latestContractQuery->execute([$employeeId]);
            $latestContract = $latestContractQuery->fetch();

            if (!$latestContract) {
                throw new RuntimeException(
                    'Karyawan belum memiliki riwayat kontrak. Pengarsipan tidak dapat dilakukan.'
                );
            }

            $today = date('Y-m-d');

            if (
                $latestContract['status'] !== 'Completed'
                || empty($latestContract['end_date'])
                || $latestContract['end_date'] >= $today
            ) {
                throw new RuntimeException(
                    'Kontrak terakhir harus berstatus Completed dan tanggal berakhirnya harus sudah lewat.'
                );
            }

            // Prevent archiving when another active or future contract exists.
            $futureContractQuery = $pdo->prepare(
                "SELECT id
                 FROM contract_histories
                 WHERE employee_id = ?
                   AND (
                       (
                           status = 'Active'
                           AND (end_date IS NULL OR end_date >= CURDATE())
                       )
                       OR (
                           start_date > CURDATE()
                           AND status <> 'Terminated'
                       )
                   )
                 LIMIT 1
                 FOR UPDATE"
            );
            $futureContractQuery->execute([$employeeId]);

            if ($futureContractQuery->fetch()) {
                throw new RuntimeException(
                    'Karyawan masih memiliki kontrak aktif atau kontrak lanjutan. Karyawan tidak dapat diarsipkan.'
                );
            }

            $update = $pdo->prepare(
                'UPDATE employees
                 SET archived_at = NOW()
                 WHERE id = ?
                   AND archived_at IS NULL'
            );
            $update->execute([$employeeId]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Pengarsipan karyawan gagal diproses.');
            }

            log_activity(
                $pdo,
                'internal',
                (int) $currentUser['id'],
                'ARCHIVE_EMPLOYEE',
                'employees',
                json_encode([
                    'employee_id' => $employeeId,
                    'employee_code' => $employee['employee_code'],
                    'full_name' => $employee['full_name'],
                    'reason' => 'Kontrak terakhir telah berakhir.',
                    'contract_id' => (int) $latestContract['id'],
                    'contract_end_date' => $latestContract['end_date'],
                ], JSON_UNESCAPED_UNICODE)
            );

            $successMessage = 'Karyawan berhasil diarsipkan dan dikeluarkan dari daftar aktif.';
            $redirectArchived = '0';

        } else {
            // RESTORE EMPLOYEE
            if ($employee['archived_at'] === null) {
                throw new RuntimeException('Karyawan belum berada dalam daftar arsip.');
            }

            $update = $pdo->prepare(
                'UPDATE employees
                 SET archived_at = NULL
                 WHERE id = ?
                   AND archived_at IS NOT NULL'
            );
            $update->execute([$employeeId]);

            if ($update->rowCount() !== 1) {
                throw new RuntimeException('Pemulihan karyawan gagal diproses.');
            }

            log_activity(
                $pdo,
                'internal',
                (int) $currentUser['id'],
                'RESTORE_EMPLOYEE',
                'employees',
                json_encode([
                    'employee_id' => $employeeId,
                    'employee_code' => $employee['employee_code'],
                    'full_name' => $employee['full_name'],
                ], JSON_UNESCAPED_UNICODE)
            );

            $successMessage = 'Karyawan berhasil dipulihkan ke daftar karyawan.';
            $redirectArchived = '1';
        }

        $pdo->commit();

        flash_set('success', $successMessage);

    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        flash_set(
            'error',
            $e instanceof RuntimeException
                ? $e->getMessage()
                : 'Terjadi kesalahan saat memproses data karyawan.'
        );

        $redirectArchived = $action === 'restore_employee' ? '1' : '0';
    }

    redirect('modules/employees/index.php?archived=' . $redirectArchived);
}

/*
|--------------------------------------------------------------------------
| CREATE EMPLOYEE
|--------------------------------------------------------------------------
*/

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'create_employee') {
    if (!verify_csrf($_POST['csrf_token'] ?? '')) {
        flash_set('error', 'Token keamanan tidak valid.');
        redirect('modules/employees/index.php');
    }

    $empCode = trim($_POST['employee_code'] ?? '');
    $fullName = trim($_POST['full_name'] ?? '');
    $email = strtolower(trim($_POST['email'] ?? ''));
    $phone = trim($_POST['phone'] ?? '');
    $department = trim($_POST['department'] ?? 'Technology');
    $position = trim($_POST['position'] ?? '');
    $joinDate = $_POST['join_date'] ?: date('Y-m-d');
    $empType = $_POST['employment_type'] ?? 'Probation';
    $ptkp = $_POST['ptkp'] ?? 'TK/0';
    $baseSalary = (float) ($_POST['base_salary'] ?? 0);
    $probSalary = (float) ($_POST['probation_salary'] ?? $baseSalary);

    if (
        $empCode === ''
        || $fullName === ''
        || !filter_var($email, FILTER_VALIDATE_EMAIL)
        || $position === ''
    ) {
        flash_set('error', 'Nomor induk karyawan, nama, email valid, dan jabatan wajib diisi.');
    } else {
        $dup = $pdo->prepare('SELECT id FROM employees WHERE employee_code = ? LIMIT 1');
        $dup->execute([$empCode]);

        if ($dup->fetchColumn()) {
            flash_set('error', "Nomor induk karyawan {$empCode} sudah terdaftar.");
        } else {
            try {
                $pdo->beginTransaction();

                $status = ($empType === 'Probation') ? 'Probation' : 'Active';

                $pdo->prepare(
                    'INSERT INTO employees (
                        employee_code, ptkp, full_name, email, phone,
                        department, position, join_date, employment_type,
                        employment_status, base_salary, probation_salary
                    )
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                )->execute([
                    $empCode,
                    $ptkp,
                    $fullName,
                    $email,
                    $phone,
                    $department,
                    $position,
                    $joinDate,
                    $empType,
                    $status,
                    $baseSalary,
                    $probSalary
                ]);

                $newEmpId = (int) $pdo->lastInsertId();

                $contractType = match ($empType) {
                    'PKWT'  => 'PKWT_1Y',
                    'PKWTT' => 'PKWTT',
                    default => 'REVIEW_3M',
                };

                $endDate = $contractType === 'PKWTT'
                    ? null
                    : date(
                        'Y-m-d',
                        strtotime(
                            $joinDate . (
                                $contractType === 'PKWT_1Y'
                                    ? ' +1 year'
                                    : ' +3 months'
                            )
                        )
                    );

                $pdo->prepare(
                    "INSERT INTO contract_histories (
                        employee_id, contract_type, start_date,
                        end_date, status, notes, created_by
                    )
                    VALUES (?, ?, ?, ?, 'Active', 'Kontrak awal karyawan', ?)"
                )->execute([
                    $newEmpId,
                    $contractType,
                    $joinDate,
                    $endDate,
                    $currentUser['id']
                ]);

                $pdo->commit();

                log_activity(
                    $pdo,
                    'internal',
                    $currentUser['id'],
                    'CREATE_EMPLOYEE',
                    'employees',
                    "Menambahkan karyawan {$fullName} ({$empCode})."
                );

                flash_set('success', "Karyawan {$fullName} ({$empCode}) berhasil ditambahkan.");

            } catch (Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }

                flash_set('error', 'Gagal menambah karyawan: ' . $e->getMessage());
            }
        }
    }

    redirect('modules/employees/index.php');
}

/*
|--------------------------------------------------------------------------
| EMPLOYEE LIST / FILTER
|--------------------------------------------------------------------------
*/

$search = trim($_GET['q'] ?? '');
$deptFilter = $_GET['dept'] ?? 'ALL';
$statusFilter = $_GET['status'] ?? 'ALL';
$showArchived = ($_GET['archived'] ?? '') === '1';

$sql = "SELECT e.*, c.application_code
        FROM employees e
        LEFT JOIN candidates c ON c.id = e.candidate_id
        WHERE e.archived_at " . ($showArchived ? 'IS NOT NULL' : 'IS NULL');

$params = [];

if ($search !== '') {
    $sql .= " AND (e.full_name LIKE ? OR e.employee_code LIKE ? OR e.email LIKE ?)";
    $like = '%' . $search . '%';

    $params[] = $like;
    $params[] = $like;
    $params[] = $like;
}

if ($deptFilter !== 'ALL') {
    $sql .= " AND e.department = ?";
    $params[] = $deptFilter;
}

if ($statusFilter !== 'ALL') {
    $sql .= " AND e.employment_status = ?";
    $params[] = $statusFilter;
}

$sql .= " ORDER BY e.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$employees = $stmt->fetchAll();

$nextCode = 'PYC-' . date('ym') . '-' . str_pad(
    (string) (count($employees) + 1),
    3,
    '0',
    STR_PAD_LEFT
);

$pageTitle = $showArchived ? 'Arsip Karyawan' : 'Employee Management';
$activeMenu = 'employees';

include dirname(__DIR__, 2) . '/includes/header.php';
?>

<!-- HEADER -->
<div class="bg-white rounded-2xl border border-pink-100 shadow-sm p-5 flex flex-wrap items-center justify-between gap-4">
    <div>
        <h2 class="text-base font-extrabold text-[#1E294B]">
            <?= $showArchived ? 'Data Karyawan Diarsipkan' : 'Data Karyawan' ?>
            (<?= count($employees) ?>)
        </h2>
        <p class="text-xs text-slate-500">
            <?= $showArchived
                ? 'Daftar karyawan yang telah dikeluarkan dari daftar aktif. Data historis tetap tersimpan.'
                : 'Kelola profil karyawan, data rekening payroll, dokumen, dan keterhubungan recruitment.' ?>
        </p>
    </div>

    <div class="flex flex-wrap items-center gap-2">
        <a href="<?= e(BASE_URL) ?>/modules/employees/index.php?archived=<?= $showArchived ? '0' : '1' ?>"
           class="px-3.5 py-2 rounded-xl bg-purple-50 text-purple-700 text-xs font-bold border border-purple-200">
            <?= $showArchived ? 'Karyawan Aktif' : 'Arsip Karyawan' ?>
        </a>

        <?php if (!$showArchived): ?>
            <a href="<?= e(BASE_URL) ?>/modules/employees/export.php?format=excel"
               class="px-3.5 py-2 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold border border-emerald-200">
                <i class="fa-solid fa-file-excel mr-1"></i> Export Excel
            </a>

            <a href="<?= e(BASE_URL) ?>/modules/employees/export.php?format=pdf"
               class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold border border-rose-200">
                <i class="fa-solid fa-file-pdf mr-1"></i> Export PDF
            </a>

            <button type="button"
                    onclick="document.getElementById('addEmpModal').classList.remove('hidden')"
                    class="px-4 py-2 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white text-xs font-bold shadow-sm">
                <i class="fa-solid fa-plus mr-1"></i> Tambah Karyawan
            </button>
        <?php endif; ?>
    </div>
</div>

<!-- FILTER -->
<form method="GET"
      class="bg-white rounded-2xl border border-pink-100 shadow-sm p-4 grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">

    <?php if ($showArchived): ?>
        <input type="hidden" name="archived" value="1">
    <?php endif; ?>

    <input type="text" name="q" value="<?= e($search) ?>"
           placeholder="Cari nama, NIK karyawan, email..."
           class="px-3.5 py-2 rounded-xl border border-pink-200">

    <select name="dept" class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
        <option value="ALL">Semua Departemen</option>
        <?php foreach (['Technology', 'HR & FAT', 'Business Operations'] as $d): ?>
            <option value="<?= e($d) ?>" <?= $deptFilter === $d ? 'selected' : '' ?>>
                <?= e($d) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <select name="status" class="px-3 py-2 rounded-xl border border-pink-200 bg-white font-semibold">
        <option value="ALL">Semua Status</option>
        <?php foreach (['Active', 'Probation', 'Offboarding', 'Resigned', 'Terminated'] as $st): ?>
            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                <?= e($st) ?>
            </option>
        <?php endforeach; ?>
    </select>

    <div class="flex gap-2">
        <button type="submit"
                class="flex-1 py-2 rounded-xl bg-[#1E294B] text-white font-bold">
            Filter
        </button>

        <a href="<?= e(BASE_URL) ?>/modules/employees/index.php<?= $showArchived ? '?archived=1' : '' ?>"
           class="px-3 py-2 rounded-xl bg-slate-100 text-slate-600 font-semibold">
            Reset
        </a>
    </div>
</form>

<!-- EMPLOYEE TABLE -->
<div class="bg-white rounded-2xl border border-pink-100 shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs sm:text-sm">
            <thead>
                <tr class="bg-pink-50/60 border-b border-pink-100 text-[11px] font-bold text-slate-500 uppercase">
                    <th class="py-3.5 px-4">Karyawan</th>
                    <th class="py-3.5 px-4">Departemen & Jabatan</th>
                    <th class="py-3.5 px-4">Tanggal Masuk</th>
                    <th class="py-3.5 px-4">Status & Tipe</th>
                    <th class="py-3.5 px-4 text-right">Aksi</th>
                </tr>
            </thead>

            <tbody class="divide-y divide-pink-50">
                <?php if (empty($employees)): ?>
                    <tr>
                        <td colspan="5" class="py-8 text-center text-slate-400">
                            <?= $showArchived
                                ? 'Belum ada karyawan yang diarsipkan.'
                                : 'Belum ada data karyawan.' ?>
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($employees as $emp): ?>
                        <tr class="hover:bg-pink-50/30">
                            <td class="py-3.5 px-4">
                                <p class="font-bold text-[#1E294B]">
                                    <?= e($emp['full_name']) ?>
                                </p>

                                <p class="text-xs text-slate-500">
                                    <?= e($emp['employee_code']) ?> • <?= e($emp['email']) ?>
                                </p>

                                <?php if (!empty($emp['application_code'])): ?>
                                    <span class="text-[10px] font-bold text-pink-600">
                                        Rekrutmen: <?= e($emp['application_code']) ?>
                                    </span>
                                <?php endif; ?>

                                <?php if ($showArchived && !empty($emp['archived_at'])): ?>
                                    <p class="text-[10px] text-rose-600 mt-1">
                                        Diarsipkan: <?= e(format_date_id(substr($emp['archived_at'], 0, 10))) ?>
                                    </p>
                                <?php endif; ?>
                            </td>

                            <td class="py-3.5 px-4">
                                <p class="font-semibold text-slate-700">
                                    <?= e($emp['position']) ?>
                                </p>
                                <p class="text-xs text-slate-500">
                                    <?= e($emp['department']) ?>
                                </p>
                            </td>

                            <td class="py-3.5 px-4 text-xs text-slate-600">
                                <?= e(format_date_id($emp['join_date'])) ?>
                            </td>

                            <td class="py-3.5 px-4">
                                <span class="px-2.5 py-1 rounded-full bg-purple-100 text-purple-800 text-xs font-bold">
                                    <?= e($emp['employment_status']) ?>
                                </span>

                                <span class="ml-1 text-xs text-slate-500">
                                    <?= e($emp['employment_type']) ?>
                                </span>
                            </td>

                            <td class="py-3.5 px-4 text-right whitespace-nowrap space-x-1.5">
                                <a href="<?= e(BASE_URL) ?>/modules/contracts/history.php?employee_id=<?= (int) $emp['id'] ?>"
                                   class="px-2.5 py-1.5 rounded-xl bg-purple-50 hover:bg-purple-100 text-purple-700 text-xs font-bold">
                                    Kontrak
                                </a>

                                <a href="<?= e(BASE_URL) ?>/modules/employees/detail.php?id=<?= (int) $emp['id'] ?>"
                                   class="px-3 py-1.5 rounded-xl bg-[#1E294B] hover:bg-slate-800 text-white text-xs font-bold">
                                    Profil & Edit
                                </a>

                                <?php if ($currentUser['role'] === 'super_admin'): ?>

                                    <?php if (!$showArchived): ?>
                                        <form method="POST"
                                              class="inline"
                                              onsubmit="return confirm('Keluarkan karyawan ini dari daftar aktif dan pindahkan ke arsip? Data profil, kontrak, dan payroll tidak akan dihapus.');">
                                            <?= csrf_field() ?>

                                            <input type="hidden" name="action" value="archive_employee">
                                            <input type="hidden" name="employee_id" value="<?= (int) $emp['id'] ?>">

                                            <button type="submit"
                                                    class="px-2.5 py-1.5 rounded-xl bg-rose-50 hover:bg-rose-100 text-rose-700 text-xs font-bold">
                                                Hapus dari Aktif
                                            </button>
                                        </form>

                                    <?php else: ?>
                                        <form method="POST"
                                              class="inline"
                                              onsubmit="return confirm('Pulihkan karyawan ini ke daftar karyawan aktif?');">
                                            <?= csrf_field() ?>

                                            <input type="hidden" name="action" value="restore_employee">
                                            <input type="hidden" name="employee_id" value="<?= (int) $emp['id'] ?>">

                                            <button type="submit"
                                                    class="px-2.5 py-1.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 text-emerald-700 text-xs font-bold">
                                                Pulihkan
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- ADD EMPLOYEE MODAL -->
<?php if (!$showArchived): ?>
<div id="addEmpModal"
     class="fixed inset-0 bg-[#1E294B]/50 z-50 hidden flex items-center justify-center p-4">

    <div class="bg-white rounded-3xl max-w-lg w-full p-6 space-y-4 shadow-xl border border-pink-100 max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between">
            <h3 class="text-base font-extrabold text-[#1E294B]">
                Tambah Karyawan Baru
            </h3>

            <button type="button"
                    onclick="document.getElementById('addEmpModal').classList.add('hidden')"
                    class="text-slate-400 hover:text-[#1E294B]">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>

        <form method="POST" class="space-y-3 text-xs sm:text-sm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_employee">

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Nomor Induk Karyawan *
                    </label>
                    <input type="text" name="employee_code" required
                           value="<?= e($nextCode) ?>"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Nama Lengkap *
                    </label>
                    <input type="text" name="full_name" required
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Email *
                    </label>
                    <input type="email" name="email" required
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        No. Telepon
                    </label>
                    <input type="text" name="phone"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Departemen *
                    </label>
                    <select name="department"
                            class="w-full px-3 py-2 rounded-xl border border-pink-200 bg-white">
                        <option value="Technology">Technology</option>
                        <option value="HR & FAT">HR & FAT</option>
                        <option value="Business Operations">Business Operations</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Jabatan *
                    </label>
                    <input type="text" name="position" required
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Tgl Masuk *
                    </label>
                    <input type="date" name="join_date" required
                           value="<?= date('Y-m-d') ?>"
                           class="w-full px-2.5 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Tipe Kerja
                    </label>
                    <select name="employment_type"
                            class="w-full px-2.5 py-2 rounded-xl border border-pink-200 bg-white">
                        <option value="Probation">Probation</option>
                        <option value="PKWT">PKWT</option>
                        <option value="PKWTT">PKWTT</option>
                        <option value="Internship">Internship</option>
                    </select>
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        PTKP
                    </label>
                    <select name="ptkp"
                            class="w-full px-2.5 py-2 rounded-xl border border-pink-200 bg-white">
                        <?php foreach (['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3', 'K/I/0'] as $p): ?>
                            <option value="<?= e($p) ?>"><?= e($p) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Gaji Probation (Rp)
                    </label>
                    <input type="number" name="probation_salary"
                           value="6000000"
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>

                <div>
                    <label class="block font-bold text-slate-700 mb-1">
                        Gaji Pokok Normal (Rp)
                    </label>
                    <input type="number" name="base_salary"
                           value="7000000" required
                           class="w-full px-3 py-2 rounded-xl border border-pink-200">
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-2">
                <button type="button"
                        onclick="document.getElementById('addEmpModal').classList.add('hidden')"
                        class="px-4 py-2 rounded-xl text-slate-600 hover:bg-slate-100 font-semibold">
                    Batal
                </button>

                <button type="submit"
                        class="px-5 py-2 rounded-xl bg-[#1E294B] text-white font-bold">
                    Simpan Karyawan
                </button>
            </div>
        </form>
    </div>
</div>
<?php endif; ?>

<?php include dirname(__DIR__, 2) . '/includes/footer.php'; ?>
