<?php
header("Content-Type: application/json");

// Aktifkan pelaporan error lengkap untuk mempermudah pemantauan
error_reporting(E_ALL);
ini_set('display_errors', 1);

$host = '45.118.132.126';
$user = 'root';
$pass = 'Adminrata2025!!'; // Sesuaikan password database Anda
$db   = 'db_pc';

$conn = new mysqli($host, $user, $pass, $db);
if ($conn->connect_error) {
    echo json_encode(["status" => "error", "message" => "Koneksi database gagal: " . $conn->connect_error]);
    exit;
}

// Perbaikan BARIS 16: Menggunakan sintaks standar tanpa named parameter 'path:'
$json_data = file_get_contents('php://input');
$data = json_decode($json_data, true);

if ($data) {
    $site_name = $conn->real_escape_string($data['site_name']);
    $pc_name   = $conn->real_escape_string($data['pc_name']);
    
    // 1. Bersihkan data lama untuk PC ini agar tidak duplikat
    if (!$conn->query("DELETE FROM storage_info WHERE pc_name = '$pc_name'")) {
        echo json_encode(["status" => "error", "message" => "Gagal menghapus data lama: " . $conn->error]);
        exit;
    }
    
    // 2. Loop dan masukkan setiap drive yang dikirim oleh Python
    foreach ($data['drives'] as $drive) {
        $device       = $conn->real_escape_string($drive['device']);
        $mountpoint   = $conn->real_escape_string($drive['mountpoint']);
        $fstype       = $conn->real_escape_string($drive['fstype']);
        $total_gb     = (float)$drive['total_gb'];
        $used_gb      = (float)$drive['used_gb'];
        $free_gb      = (float)$drive['free_gb'];
        $percent_used = (float)$drive['percent_used'];
        
        $sql = "INSERT INTO storage_info (site_name, pc_name, device, mountpoint, fstype, total_gb, used_gb, free_gb, percent_used) 
                VALUES ('$site_name', '$pc_name', '$device', '$mountpoint', '$fstype', $total_gb, $used_gb, $free_gb, $percent_used)";
        
        if (!$conn->query($sql)) {
            echo json_encode(["status" => "error", "message" => "Gagal simpan data drive $device: " . $conn->error]);
            exit;
        }
    }
    
    echo json_encode(["status" => "success", "message" => "Data berhasil disimpan untuk PC: $pc_name"]);
} else {
    echo json_encode(["status" => "error", "message" => "Data JSON dari Python kosong atau tidak valid"]);
}
$conn->close();
?>