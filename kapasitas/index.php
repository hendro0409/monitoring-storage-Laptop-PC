<?php
// Set zona waktu default ke WIB
date_default_timezone_set('Asia/Jakarta');

$host = '45.118.132.126';
$user = 'root';
$pass = 'Adminrata2025!!'; 
$db   = 'db_pc';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    die("Koneksi gagal: " . $conn->connect_error);
}

// ==========================================
// PROSES AJAX UPDATE WILAYAH (PERMANEN KE SITE_MAPPING)
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'update_wilayah') {
    $site_target = $conn->real_escape_string($_POST['site_name_target']);
    $wilayah_baru = $conn->real_escape_string($_POST['wilayah_baru']);
    
    $update_query = "INSERT INTO site_mapping (site_name, wilayah) 
                     VALUES ('$site_target', '$wilayah_baru') 
                     ON DUPLICATE KEY UPDATE wilayah = '$wilayah_baru'";
                     
    if ($conn->query($update_query)) {
        echo json_encode(['status' => 'success']);
    } else {
        echo json_encode(['status' => 'error', 'message' => $conn->error]);
    }
    exit;
}

// 1. Ambil Ringkasan Metadata untuk Stat Cards Utama (Menghitung semua PC aktif)
$total_pc_query = "SELECT COUNT(DISTINCT pc_name) as total_pc FROM storage_info";
$total_pc = $conn->query($total_pc_query)->fetch_assoc()['total_pc'] ?? 0;

// Menghitung total seluruh wilayah unik tanpa batas
$total_site_query = "SELECT COUNT(DISTINCT COALESCE(NULLIF(m.wilayah, ''), NULLIF(s.wilayah, ''), 'Belum Dikelompokkan')) as total_site 
                     FROM storage_info s 
                     LEFT JOIN site_mapping m ON s.site_name = m.site_name";
$total_site = $conn->query($total_site_query)->fetch_assoc()['total_site'] ?? 0;

$alert_query = "SELECT COUNT(*) as total_alert FROM storage_info WHERE percent_used > 85 OR free_gb < 20";
$total_alert = $conn->query($alert_query)->fetch_assoc()['total_alert'] ?? 0;

// 2. AMBIL DATA KHUSUS UNTUK NOTIFIKASI YANG KRITIS
$critical_storage_query = "SELECT s.site_name, COALESCE(NULLIF(m.wilayah, ''), s.wilayah) as wilayah, s.pc_name, s.mountpoint, s.total_gb, s.used_gb, s.free_gb, s.percent_used, s.waktu_cek 
                           FROM storage_info s 
                           LEFT JOIN site_mapping m ON s.site_name = m.site_name
                           WHERE s.free_gb < 20 OR s.percent_used > 85 
                           ORDER BY s.percent_used DESC";
$critical_result = $conn->query($critical_storage_query);

// 3. Ambil daftar semua Kelompok Wilayah secara berurutan (Menampilkan Semua Kluster)
$site_query = "SELECT DISTINCT COALESCE(NULLIF(m.wilayah, ''), NULLIF(s.wilayah, ''), 'Belum Dikelompokkan') as nama_wilayah 
               FROM storage_info s
               LEFT JOIN site_mapping m ON s.site_name = m.site_name 
               ORDER BY nama_wilayah ASC";
$site_result = $conn->query($site_query);

$site_list = [];
if ($site_result->num_rows > 0) {
    while ($row = $site_result->fetch_assoc()) {
        $site_list[] = $row['nama_wilayah'];
    }
}
?>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Infrastructure Storage Report</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        body { 
            font-family: 'Plus Jakarta Sans', sans-serif; 
            background: linear-gradient(135deg, #f1f5f9 0%, #cbd5e1 100%);
            min-height: 100vh;
            color: #0f172a;
        }
        .glass-header {
            background: rgba(255, 255, 255, 0.75);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(226, 232, 240, 0.8);
            z-index: 1030;
        }
        .stat-card {
            border-radius: 14px;
            padding: 16px;
            color: white;
            box-shadow: 0 4px 15px rgba(15, 23, 42, 0.08);
            transition: transform 0.2s;
        }
        .stat-card:hover { transform: translateY(-2px); }

        .sticky-site-header {
            position: sticky;
            top: 75px;
            z-index: 100;
            background: rgba(15, 23, 42, 0.95);
            backdrop-filter: blur(8px);
            color: white;
            padding: 12px 20px;
            border-radius: 12px;
            box-shadow: 0 4px 10px rgba(0,0,0,0.1);
        }

        .row-kritis { background-color: #fff5f5 !important; border-left: 4px solid #ef4444 !important; }
        .row-waspada { background-color: #fefce8 !important; border-left: 4px solid #f59e0b !important; }
        .row-aman { border-left: 4px solid #10b981 !important; }

        .progress-custom {
            height: 6px;
            border-radius: 3px;
            background-color: rgba(0, 0, 0, 0.08);
            overflow: hidden;
            max-width: 180px;
        }

        @keyframes pulse-red {
            0% { box-shadow: inset 0 0 0 0 rgba(239, 68, 68, 0.2); }
            70% { box-shadow: inset 0 0 10px 4px rgba(239, 68, 68, 0.15); }
            100% { box-shadow: inset 0 0 0 0 rgba(239, 68, 68, 0); }
        }
        .pulse-danger { animation: pulse-red 1.8s infinite; }

        .quick-nav-badge { transition: all 0.2s; cursor: pointer; text-decoration: none; }
        .quick-nav-badge:hover { transform: scale(1.05); background-color: #0f172a !important; color: #fff !important; }

        .table-container {
            background: rgba(255, 255, 255, 0.9);
            backdrop-filter: blur(10px);
            border-radius: 12px;
            overflow: hidden;
            border: 1px solid rgba(226, 232, 240, 0.8);
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.03);
        }
        .btn-edit-wilayah {
            padding: 2px 6px;
            font-size: 0.75rem;
            opacity: 0.6;
            transition: opacity 0.2s;
        }
        .searchable-card:hover .btn-edit-wilayah { opacity: 1; }
    </style>
</head>
<body>

<!-- NAVBAR UTAMA -->
<div class="glass-header sticky-top py-3 mb-4 shadow-sm">
    <div class="container-fluid px-4 d-flex flex-column flex-sm-row justify-content-between align-items-sm-center gap-3">
        <div>
            <h4 class="fw-bold m-0 text-dark"><i class="bi bi-hdd-network text-primary me-2"></i>Infrastructure Storage Monitor</h4>
            <small class="text-muted">Manajemen & Pemetaan Seluruh Perangkat Wilayah Kerja Kerja Terpusat</small>
        </div>
        <div class="input-group input-group-sm" style="max-width: 320px;">
            <span class="input-group-text bg-white text-muted border-end-0"><i class="bi bi-search"></i></span>
            <input type="text" id="global-search" class="form-control border-start-0" placeholder="Cari Wilayah, Sub-Site, PC...">
        </div>
    </div>
</div>

<div class="container-fluid px-4">
    
    <!-- STAT CARDS (Menampilkan Total Riil Komputer Terdeteksi) -->
    <div class="row g-3 mb-4">
        <div class="col-md-4">
            <div class="stat-card d-flex align-items-center justify-content-between" style="background: linear-gradient(135deg, #1e40af 0%, #3b82f6 100%);">
                <div>
                    <h6 class="text-white-50 small mb-1">Total Komputer Terkoneksi</h6>
                    <h3 class="fw-bold m-0"><?php echo $total_pc; ?> Devices</h3>
                </div>
                <i class="bi bi-laptop fs-3 text-white-50"></i>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card d-flex align-items-center justify-content-between" style="background: linear-gradient(135deg, #065f46 0%, #10b981 100%);">
                <div>
                    <h6 class="text-white-50 small mb-1">Total Distribusi Kluster</h6>
                    <h3 class="fw-bold m-0"><?php echo $total_site; ?> Kluster</h3>
                </div>
                <i class="bi bi-geo-alt fs-3 text-white-50"></i>
            </div>
        </div>
        <div class="col-md-4">
            <div class="stat-card d-flex align-items-center justify-content-between" style="background: linear-gradient(135deg, #991b1b 0%, #ef4444 100%);">
                <div>
                    <h6 class="text-white-50 small mb-1">Kapasitas Kritis</h6>
                    <h3 class="fw-bold m-0"><?php echo $total_alert; ?> Drives</h3>
                </div>
                <i class="bi bi-exclamation-triangle fs-3 text-white-50"></i>
            </div>
        </div>
    </div>

    <!-- DATA PERANGKAT KRITIS -->
    <?php if ($critical_result && $critical_result->num_rows > 0): ?>
        <div class="p-3 mb-5 border border-danger border-2 rounded-4" style="background-color: rgba(254, 242, 242, 0.85); backdrop-filter: blur(10px);">
            <div class="d-flex align-items-center mb-3">
                <i class="bi bi-exclamation-octagon-fill text-danger fs-4 me-2"></i>
                <h5 class="m-0 fw-bold text-danger">DAFTAR HARDDISK INDIKASI KRITIS</h5>
            </div>
            <div class="table-responsive table-container bg-white shadow-sm" style="max-height: 280px; overflow-y: auto;">
                <table class="table table-hover align-middle m-0">
                    <thead class="table-danger sticky-top">
                        <tr style="font-size: 0.85rem;">
                            <th>WILAYAH INDUK</th>
                            <th>SITE ASLI</th>
                            <th>NAMA KOMPUTER</th>
                            <th>DRIVE</th>
                            <th>SISA BEBAS</th>
                            <th>PENGGUNAAN (%)</th>
                            <th>WAKTU SINKRON</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($row = $critical_result->fetch_assoc()): ?>
                            <tr class="row-kritis pulse-danger searchable-card" data-site="<?php echo htmlspecialchars(strtolower($row['site_name'])); ?>" data-wilayah="<?php echo htmlspecialchars(strtolower($row['wilayah'])); ?>" style="font-size: 0.85rem;">
                                <td class="fw-bold text-dark"><?php echo htmlspecialchars($row['wilayah'] ?: 'Belum Diatur'); ?></td>
                                <td class="text-muted small"><?php echo htmlspecialchars($row['site_name']); ?></td>
                                <td class="fw-bold target-pc"><?php echo htmlspecialchars($row['pc_name']); ?></td>
                                <td><span class="badge bg-danger font-monospace target-drive"><?php echo htmlspecialchars($row['mountpoint']); ?></span></td>
                                <td class="font-monospace fw-bold text-danger"><?php echo number_format($row['free_gb'], 1); ?> GB</td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress progress-custom w-100"><div class="progress-bar bg-danger" style="width: <?php echo $row['percent_used']; ?>%"></div></div>
                                        <strong class="text-danger font-monospace"><?php echo $row['percent_used']; ?>%</strong>
                                    </div>
                                </td>
                                <td class="text-muted font-monospace small"><?php echo $row['waktu_cek'] ? date('d/m/Y H:i', strtotime($row['waktu_cek'])) : '-'; ?></td>
                            </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>

    <!-- JUMP TO SHORTCUT -->
    <div class="bg-white border rounded-3 p-2.5 mb-4 shadow-sm d-flex align-items-center gap-2 flex-wrap">
        <small class="text-muted fw-bold font-monospace px-2">KLUSTER WILAYAH:</small>
        <?php foreach ($site_list as $s_name): ?>
            <a href="#site-sec-<?php echo md5($s_name); ?>" class="badge bg-light text-dark border quick-nav-badge py-2 px-3 font-monospace">
                <i class="bi bi-geo-fill text-primary me-1"></i><?php echo htmlspecialchars($s_name); ?>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- GENERATE TABEL BERDASARKAN KOLOM WILAYAH GABUNGAN -->
    <?php 
    if (!empty($site_list)): 
        foreach ($site_list as $nama_wilayah):
            // Query filter looping tabel utama berdasarkan kolom wilayah tanpa batasan jumlah baris
            if ($nama_wilayah === 'Belum Dikelompokkan') {
                $pc_query = "SELECT s.*, COALESCE(NULLIF(m.wilayah, ''), s.wilayah) as wilayah 
                             FROM storage_info s 
                             LEFT JOIN site_mapping m ON s.site_name = m.site_name
                             WHERE (m.wilayah IS NULL OR m.wilayah = '') AND (s.wilayah IS NULL OR s.wilayah = '')
                             ORDER BY s.site_name ASC, s.pc_name ASC";
            } else {
                $pc_query = "SELECT s.*, COALESCE(NULLIF(m.wilayah, ''), s.wilayah) as wilayah 
                             FROM storage_info s 
                             LEFT JOIN site_mapping m ON s.site_name = m.site_name
                             WHERE m.wilayah = '" . $conn->real_escape_string($nama_wilayah) . "' 
                                OR (m.wilayah IS NULL AND s.wilayah = '" . $conn->real_escape_string($nama_wilayah) . "')
                             ORDER BY s.site_name ASC, s.pc_name ASC";
            }
            $pc_result = $conn->query($pc_query);
    ?>
            <div id="site-sec-<?php echo md5($nama_wilayah); ?>" class="mb-5 site-section-block">
                
                <div class="sticky-site-header d-flex justify-content-between align-items-center mb-3">
                    <h6 class="m-0 fw-bold text-uppercase tracking-wider"><i class="bi bi-geo-alt-fill me-2 text-info"></i>WILAYAH INDUK: <?php echo htmlspecialchars($nama_wilayah); ?></h6>
                    <span class="badge bg-white text-dark font-monospace fw-bold"><?php echo $pc_result->num_rows; ?> Perangkat Aktif</span>
                </div>
                
                <div class="table-responsive table-container">
                    <table class="table table-hover align-middle m-0">
                        <thead class="table-dark">
                            <tr style="font-size: 0.85rem;">
                                <th style="width: 15%;">Wilayah Utama</th>
                                <th style="width: 18%;">Nama Komputer</th>
                                <th style="width: 15%;">Sub-Site / Sumber Data</th>
                                <th style="width: 7%;">Drive</th>
                                <th style="width: 9%;">Total Size</th>
                                <th style="width: 9%;">Sisa Bebas</th>
                                <th style="width: 14%;">Kapasitas Terpakai (%)</th>
                                <th style="width: 15%;">Waktu Sinkron</th>
                                <th style="width: 8%;" class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php 
                            if($pc_result->num_rows > 0):
                                while ($row = $pc_result->fetch_assoc()):
                                    $free_space = $row['free_gb'];
                                    if ($free_space < 20 || $row['percent_used'] > 85) { 
                                        $row_class = "row-kritis"; $badge_color = "bg-danger"; $text_free_color = "text-danger fw-bold"; $bar_color = "bg-danger"; $status_text = "KRITIS";
                                    } elseif ($row['percent_used'] > 70) { 
                                        $row_class = "row-waspada"; $badge_color = "bg-warning text-dark"; $text_free_color = "text-warning fw-bold"; $bar_color = "bg-warning"; $status_text = "WASPADA";
                                    } else { 
                                        $row_class = "row-aman"; $badge_color = "bg-success"; $text_free_color = "text-success"; $bar_color = "bg-success"; $status_text = "AMAN";
                                    }
                            ?>
                                    <tr class="<?php echo $row_class; ?> searchable-card" data-site="<?php echo htmlspecialchars(strtolower($row['site_name'])); ?>" data-wilayah="<?php echo htmlspecialchars(strtolower($row['wilayah'])); ?>" style="font-size: 0.85rem;">
                                        <td>
                                            <div class="d-flex align-items-center justify-content-between gap-1">
                                                <span class="fw-semibold text-dark"><i class="bi bi-geo-alt text-secondary me-1"></i><?php echo htmlspecialchars($row['wilayah'] ?: 'Belum Diatur'); ?></span>
                                                <button class="btn btn-outline-secondary btn-edit-wilayah shadow-sm" 
                                                        onclick="bukaModalEdit('<?php echo htmlspecialchars($row['site_name'], ENT_QUOTES); ?>', '<?php echo htmlspecialchars($row['wilayah'], ENT_QUOTES); ?>')" 
                                                        title="Ubah Wilayah Utama">
                                                    <i class="bi bi-pencil-square"></i> Set
                                                </button>
                                            </div>
                                        </td>
                                        <td class="fw-semibold target-pc"><i class="bi bi-display text-muted me-2"></i><?php echo htmlspecialchars($row['pc_name']); ?></td>
                                        <td class="target-site">
                                            <span class="fw-medium text-dark"><?php echo htmlspecialchars($row['site_name']); ?></span>
                                        </td>
                                        <td><span class="badge <?php echo $badge_color; ?> font-monospace target-drive"><?php echo htmlspecialchars($row['mountpoint']); ?></span></td>
                                        <td class="font-monospace"><?php echo number_format($row['total_gb'], 0); ?> GB</td>
                                        <td class="font-monospace <?php echo $text_free_color; ?>"><?php echo number_format($free_space, 1); ?> GB</td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="progress progress-custom w-100"><div class="progress-bar <?php echo $bar_color; ?>" style="width: <?php echo $row['percent_used']; ?>%"></div></div>
                                                <span class="font-monospace fw-bold"><?php echo $row['percent_used']; ?>%</span>
                                            </div>
                                        </td>
                                        <td class="text-muted font-monospace small">
                                            <?php echo $row['waktu_cek'] ? date('d/m/Y H:i', strtotime($row['waktu_cek'])) : '-'; ?>
                                        </td>
                                        <td class="text-end"><span class="badge <?php echo $badge_color; ?> font-monospace" style="font-size: 0.65rem;"><?php echo $status_text; ?></span></td>
                                    </tr>
                            <?php 
                                endwhile;
                            endif; 
                            ?>
                        </tbody>
                    </table>
                </div>
            </div>
    <?php 
        endforeach;
    endif; 
    ?>
</div>

<!-- MODAL POPUP EDIT WILAYAH INTERAKTIF -->
<div class="modal fade" id="modalEditWilayah" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header bg-dark text-white">
                <h6 class="modal-title fw-bold"><i class="bi bi-geo-alt me-2"></i>Atur Penempatan Wilayah Induk</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="form-edit-wilayah">
                    <div class="mb-3">
                        <label class="form-label small text-muted">Nama Sub-Site Asli (Dari Client)</label>
                        <input type="text" id="modal-site-name" class="form-control bg-light" readonly>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-bold">Petakan ke Wilayah Utama</label>
                        <input type="text" id="modal-wilayah-baru" class="form-control" placeholder="Contoh: Menteng, Bandung, Surabaya, Puri">
                        <div class="form-text text-muted" style="font-size: 0.75rem;">Menuliskan nama wilayah yang sama akan menggabungkan sub-site ini ke kelompok wilayah tersebut.</div>
                    </div>
                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-sm btn-primary px-3">Simpan Perubahan</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
    const bootstrapModal = new bootstrap.Modal(document.getElementById('modalEditWilayah'));

    function bukaModalEdit(siteName, wilayahSekarang) {
        document.getElementById('modal-site-name').value = siteName;
        document.getElementById('modal-wilayah-baru').value = wilayahSekarang === 'Belum Dikelompokkan' ? '' : wilayahSekarang;
        bootstrapModal.show();
    }

    document.getElementById('form-edit-wilayah').addEventListener('submit', function(e) {
        e.preventDefault();
        const siteName = document.getElementById('modal-site-name').value;
        const wilayahBaru = document.getElementById('modal-wilayah-baru').value;

        const formData = new FormData();
        formData.append('action', 'update_wilayah');
        formData.append('site_name_target', siteName);
        formData.append('wilayah_baru', wilayahBaru);

        fetch(window.location.href, {
            method: 'POST',
            body: formData
        })
        .then(res => res.json())
        .then(data => {
            if(data.status === 'success') {
                bootstrapModal.hide();
                window.location.reload(); 
            } else {
                alert('Gagal memperbarui data: ' + data.message);
            }
        });
    });

    document.getElementById('global-search').addEventListener('keyup', function() {
        const query = this.value.toLowerCase();
        
        document.querySelectorAll('.site-section-block').forEach(section => {
            let visibleRows = 0;
            const rows = section.querySelectorAll('.searchable-card');
            
            rows.forEach(row => {
                const pcName = row.querySelector('.target-pc').textContent.toLowerCase();
                const driveName = row.querySelector('.target-drive').textContent.toLowerCase();
                const siteName = row.getAttribute('data-site');
                const wilayahName = row.getAttribute('data-wilayah');
                
                if (pcName.includes(query) || driveName.includes(query) || siteName.includes(query) || wilayahName.includes(query)) {
                    row.style.setProperty("display", "", "important");
                    visibleRows++;
                } else {
                    row.style.setProperty("display", "none", "important");
                }
            });

            if (query !== "" && visibleRows === 0) {
                section.style.setProperty("display", "none", "important");
            } else {
                section.style.setProperty("display", "", "important");
            }
        });
    });
</script>
</body>
</html>