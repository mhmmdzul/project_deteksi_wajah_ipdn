<?php
// kelola_dataset.php
session_start();
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

$upload_message = '';
$train_status_message = '';
$train_log_output = '';
$message_class = '';

$base_dataset_dir = 'dataset_face/Dataset/';
$user_data_file = 'user_data.json';

// --- FUNGSI UNTUK MEMBACA DAN MENULIS JSON ---
function getUserData($file) {
    if (!file_exists($file)) return [];
    $json_data = file_get_contents($file);
    $data = json_decode($json_data, true);
    return is_array($data) ? $data : [];
}

function saveUserData($file, $data) {
    $json_data = json_encode($data, JSON_PRETTY_PRINT);
    file_put_contents($file, $json_data);
}

// Proses Form Upload Dataset (Logika PHP tetap sama)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['submit_dataset'])) {
    $person_name = trim($_POST['person_name']);
    $person_npp = trim($_POST['person_npp']);
    if (!empty($person_name) && !empty($person_npp) && isset($_FILES['dataset_images'])) {
        $folder_name = strtolower(str_replace(' ', '_', preg_replace('/[^a-zA-Z0-9\s]/', '', $person_name)));
        $person_dir = $base_dataset_dir . $folder_name;
        if (!is_dir($person_dir)) { mkdir($person_dir, 0777, true); }
        $all_users = getUserData($user_data_file);
        $all_users[$folder_name] = ['full_name' => $person_name, 'npp' => $person_npp];
        saveUserData($user_data_file, $all_users);
        $file_count = count($_FILES['dataset_images']['name']);
        $uploaded_count = 0;
        for ($i = 0; $i < $file_count; $i++) {
            if ($_FILES['dataset_images']['error'][$i] === UPLOAD_ERR_OK) {
                $file_tmp_name = $_FILES['dataset_images']['tmp_name'][$i];
                $file_name = basename($_FILES['dataset_images']['name'][$i]);
                $target_file = $person_dir . '/' . uniqid() . '_' . $file_name;
                if (move_uploaded_file($file_tmp_name, $target_file)) {
                    $uploaded_count++;
                }
            }
        }
        $upload_message = "Berhasil! {$uploaded_count} gambar dan data untuk '{$person_name}' (NPP: {$person_npp}) telah disimpan.";
    } else {
        $upload_message = "Nama, NPP, dan file gambar tidak boleh kosong.";
    }
}

// Proses Training Model (Logika PHP tetap sama)
if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_POST['train_model'])) {
    set_time_limit(300);
    $command = escapeshellcmd("python train_model.py");
    $output = shell_exec($command . ' 2>&1');
    
    if (strpos($output, "--- [Proses Training Selesai] ---") !== false) {
        $train_status_message = "<strong>Training Model Berhasil!</strong> Model telah diperbarui dengan data terbaru.";
        $message_class = 'success';
    } else {
        $train_status_message = "<strong>Training Model Gagal!</strong> Terjadi kesalahan selama proses. Silakan periksa log di bawah ini.";
        $message_class = 'error';
        $train_log_output = "<pre>" . htmlspecialchars($output) . "</pre>";
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Kelola Dataset - Dashboard</title><link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin><link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body { height: 100%; width: 100%; margin: 0; padding: 0; overflow: hidden; font-family: 'Poppins', sans-serif; background-color: #f4f7fa; }
        :root {
            --primary-color: #0d6efd; --success-color: #198754; --warning-color: #ffc107;
            --danger-color: #dc3545; --light-gray: #f8f9fa; --dark-gray: #6c757d;
            --text-color: #212529; --border-radius: 12px; --shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }
        .app-container { display: flex; height: 100vh; }
        .sidebar {
            width: 260px; background-color: #111827; color: #d1d5db; display: flex;
            flex-direction: column; padding: 20px; flex-shrink: 0;
        }
        .sidebar-header { text-align: center; margin-bottom: 40px; }
        .sidebar-header h2 { color: #fff; font-weight: 700; }
        .sidebar-nav ul { list-style: none; padding: 0; margin: 0; }
        .sidebar-nav li { margin-bottom: 10px; }
        .sidebar-nav a {
            display: flex; align-items: center; padding: 12px 15px; border-radius: 8px;
            text-decoration: none; color: #d1d5db; font-weight: 500; transition: background-color 0.3s ease, color 0.3s ease;
        }
        .sidebar-nav a:hover { background-color: #374151; color: #fff; }
        .sidebar-nav a.active { background-color: var(--primary-color); color: #fff; }
        .sidebar-nav a svg { width: 24px; height: 24px; margin-right: 15px;}
        .sidebar-footer { margin-top: auto; text-align: center; }
        .user-info { display: flex; align-items: center; gap: 10px; padding: 15px; background-color: #1f2937; border-radius: 8px; }
        .user-info span { color: #fff; }
        .logout-button {
            display: block; width: 100%; margin-top: 15px; padding: 10px; border-radius: 8px;
            text-decoration: none; color: #fca5a5; background-color: #991b1b;
            font-weight: 500; transition: background-color 0.3s ease;
        }
        .logout-button:hover { background-color: #b91c1c; color: #fff; }
        .main-content { flex-grow: 1; padding: 40px; overflow-y: auto; }
        .card {
            background-color: #fff; padding: 40px; border-radius: var(--border-radius); box-shadow: var(--shadow);
            max-width: 900px; width: 100%; margin: 0 auto;
        }
        h1, h2 { font-weight: 600; text-align: left; }
        .form-group { margin-bottom: 20px; text-align: left; }
        .form-group label { display: block; margin-bottom: 8px; font-weight: 500; }
        .form-group input { width: 100%; padding: 12px; border: 1px solid #ced4da; border-radius: 8px; font-size: 16px; box-sizing: border-box; }
        button {
            background: linear-gradient(45deg, #0d6efd, #0dcaf0); color: white; padding: 12px 30px;
            border: none; border-radius: 50px; cursor: pointer; font-size: 16px;
            font-weight: 500; margin-top: 10px; transition: all 0.3s ease; width: 100%;
        }
        button.train-button { background: linear-gradient(45deg, #198754, #20c997); }
        .message { padding: 15px; border-radius: 8px; margin-top: 20px; text-align: left; font-weight: 500; }
        .message.success { color: #0f5132; background-color: #d1e7dd; border: 1px solid #badbcc; }
        .message.error { color: #842029; background-color: #f8d7da; border: 1px solid #f5c2c7; }
        .message.info { max-height: 250px; overflow-y: auto; background-color: #e2e3e5; color: #343a40; font-family: monospace; font-size: 0.9em; white-space: pre-wrap; margin-top: 10px;}
        .section { margin-bottom: 40px; border-bottom: 1px solid #dee2e6; padding-bottom: 20px; text-align: left; }
        
        /* CSS Tambahan untuk pratinjau gambar */
        .image-preview {
            display: flex;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 15px;
            justify-content: center;
        }
        .image-preview .img-container {
            position: relative;
            width: 100px;
            height: 100px;
            overflow: hidden;
            border-radius: 8px;
            border: 1px solid #ddd;
        }
        .image-preview .img-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
    </style>
</head>
<body>
    <div class="app-container">
        <nav class="sidebar">
            <div class="sidebar-header"><h2>Deteksi Wajah</h2></div>
            <ul class="sidebar-nav">
                <li><a href="app.php"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h15A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" /></svg><span>Deteksi Wajah</span></a></li>
                <li><a href="kelola_dataset.php" class="active"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375" /></svg><span>Kelola Dataset</span></a></li>
            </ul>
            <div class="sidebar-footer">
                <div class="user-info"><svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:24px; height:24px;"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z" /></svg><span>Halo, <strong><?php echo htmlspecialchars($_SESSION['username'] ?? 'Admin'); ?></strong></span></div>
                <a href="logout.php" class="logout-button">Logout</a>
            </div>
        </nav>

        <main class="main-content">
            <div class="card">
                <h1>Kelola Dataset Wajah</h1>
                <div class="section">
                    <h2>1. Tambah Data</h2>
                    <form action="kelola_dataset.php" method="post" enctype="multipart/form-data">
                        <div class="form-group"><label for="person_name">Nama Lengkap</label><input type="text" name="person_name" id="person_name" required placeholder="Contoh: Budi Santoso"></div>
                        <div class="form-group"><label for="person_npp">NPP</label><input type="text" name="person_npp" id="person_npp" required placeholder="Contoh: 32.0001"></div>
                        <div class="form-group">
                            <label for="dataset_images">Pilih Gambar (Bisa pilih lebih dari satu)</label>
                            <input type="file" name="dataset_images[]" id="dataset_images" multiple required accept="image/png, image/jpeg, image/jpg">
                            <div class="image-preview" id="image-preview"></div>
                        </div>
                        <button type="submit" name="submit_dataset">Simpan Data & Unggah Gambar</button>
                    </form>
                    <?php if (!empty($upload_message)): ?>
                        <div class="message success"><?php echo $upload_message; ?></div>
                    <?php endif; ?>
                </div>

                <div class="section">
                    <h2>2. Latih Ulang Model</h2>
                    <p style="color: #6c757d;">Klik tombol ini setelah Anda selesai menambah atau mengubah data. Proses ini akan memperbarui model dengan semua data terbaru.</p>
                    <form action="kelola_dataset.php" method="post">
                        <button type="submit" name="train_model" class="train-button">Mulai Training Model</button>
                    </form>

                    <?php if (!empty($train_status_message)): ?>
                        <div class="message <?php echo $message_class; ?>">
                            <?php echo $train_status_message; ?>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (!empty($train_log_output)): ?>
                        <div class="message info">
                            <strong>Log Teknis:</strong>
                            <?php echo $train_log_output; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </main>
    </div>

<script>
    // Skrip untuk pratinjau gambar
    const datasetInput = document.getElementById('dataset_images');
    const imagePreviewContainer = document.getElementById('image-preview');

    datasetInput.addEventListener('change', function(event) {
        // Hapus pratinjau lama
        imagePreviewContainer.innerHTML = '';
        
        // Loop setiap file yang dipilih
        const files = event.target.files;
        if (files) {
            for (let i = 0; i < files.length; i++) {
                const file = files[i];
                if (file.type.startsWith('image/')) {
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        const imgContainer = document.createElement('div');
                        imgContainer.className = 'img-container';
                        
                        const imgElement = document.createElement('img');
                        imgElement.src = e.target.result;
                        imgElement.alt = 'Pratinjau Gambar';
                        
                        imgContainer.appendChild(imgElement);
                        imagePreviewContainer.appendChild(imgContainer);
                    };
                    reader.readAsDataURL(file);
                }
            }
        }
    });
</script>
</body>
</html>
