<?php
// app.php
session_start();

// Cek apakah pengguna sudah login
if (!isset($_SESSION['loggedin']) || $_SESSION['loggedin'] !== true) {
    header("Location: login.php");
    exit;
}

// Sertakan file koneksi database
include 'database.php';

// Inisialisasi variabel untuk menampilkan hasil
$prediction_result = '';
$uploaded_image_path = '';
$error_message = '';
$is_known = false;
$full_name = 'Tidak Dikenali';
$npp = 'Tidak Dikenali';

// Muat data pengguna dari user_data.json
$user_data_json = file_get_contents('user_data.json');
if ($user_data_json === false) {
    $error_message = "Error: File data pengguna (user_data.json) tidak ditemukan.";
} else {
    $user_data = json_decode($user_data_json, true);
    if ($user_data === null) {
        $error_message = "Error: Format data pengguna tidak valid.";
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_FILES["gambarWajah"])) {
    $target_dir = "uploads/";
    if (!file_exists($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    $image_extension = strtolower(pathinfo($_FILES["gambarWajah"]["name"], PATHINFO_EXTENSION));
    $unique_filename = uniqid() . '.' . $image_extension;
    $target_file = $target_dir . $unique_filename;
    
    $uploadOk = 1;
    $allowed_types = ['jpg', 'jpeg', 'png'];

    $check = getimagesize($_FILES["gambarWajah"]["tmp_name"]);
    if($check === false) {
        $error_message = "File yang diupload bukan gambar.";
        $uploadOk = 0;
    }

    if(!in_array($image_extension, $allowed_types)) {
        $error_message = "Maaf, hanya file JPG, JPEG, & PNG yang diizinkan.";
        $uploadOk = 0;
    }

    if ($uploadOk == 0) {
        $error_message = "Maaf, file Anda gagal diupload. " . $error_message;
    } else {
        if (move_uploaded_file($_FILES["gambarWajah"]["tmp_name"], $target_file)) {
            $uploaded_image_path = $target_file;
            
            $command = escapeshellcmd("python predict.py " . escapeshellarg($uploaded_image_path));
            $prediction_result = trim(shell_exec($command));
            
            if (strpos($prediction_result, 'Tidak Dikenali') === false && !empty($prediction_result)) {
                $is_known = true;
                
                if (isset($user_data[$prediction_result])) {
                    $full_name = $user_data[$prediction_result]['full_name'];
                    $npp = $user_data[$prediction_result]['npp'];

                    // Logika untuk menyimpan ke database
                    if ($conn) {
                        // Periksa apakah data sudah ada
                        $stmt = $conn->prepare("SELECT COUNT(*) FROM `users` WHERE nama = ?");
                        $stmt->bind_param("s", $prediction_result);
                        $stmt->execute();
                        $stmt->bind_result($count);
                        $stmt->fetch();
                        $stmt->close();
                        
                        if ($count > 0) {
                            // Perbarui data yang sudah ada
                            $stmt = $conn->prepare("UPDATE `users` SET `npp` = ?, `created_at` = NOW() WHERE nama = ?");
                            $stmt->bind_param("ss", $npp, $prediction_result);
                            $stmt->execute();
                            $stmt->close();
                        } else {
                            // Sisipkan data baru
                            $stmt = $conn->prepare("INSERT INTO `users` (nama, npp, created_at) VALUES (?, ?, NOW())");
                            $stmt->bind_param("ss", $prediction_result, $npp);
                            $stmt->execute();
                            $stmt->close();
                        }
                    }
                } else {
                    $full_name = htmlspecialchars($prediction_result);
                    $npp = "Data tidak ditemukan";
                }
            } else {
                $full_name = "Tidak Dikenali";
                $npp = "Tidak Dikenali";
            }
            // Simpan hasil ke session agar bisa ditampilkan setelah redirect
            $_SESSION['result'] = [
                'prediction_result' => $prediction_result,
                'uploaded_image_path' => $uploaded_image_path,
                'is_known' => $is_known,
                'full_name' => $full_name,
                'npp' => $npp,
                'error_message' => ''
            ];
            // Redirect ke halaman yang sama untuk menghindari resubmission
            header("Location: app.php");
            exit;
        } else {
            $error_message = "Maaf, terjadi error saat mengupload file Anda.";
        }
    }
}

// Ambil hasil dari session jika ada
if (isset($_SESSION['result'])) {
    extract($_SESSION['result']);
    unset($_SESSION['result']); // Hapus data setelah diambil
}

// Tutup koneksi database
if ($conn) {
    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Deteksi Wajah - Dashboard</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* CSS yang sama dengan versi sebelumnya */
        *, *::before, *::after { box-sizing: border-box; }
        html, body {
            height: 100%; width: 100%; margin: 0; padding: 0; overflow: hidden;
            font-family: 'Poppins', sans-serif; background-color: #f4f7fa;
        }
        :root {
            --primary-color: #0d6efd; --success-color: #198754; --warning-color: #ffc107;
            --danger-color: #dc3545; --light-gray: #f8f9fa; --dark-gray: #6c757d;
            --text-color: #212529; --border-radius: 12px; --shadow: 0 8px 25px rgba(0, 0, 0, 0.1);
        }
        .app-container { display: flex; height: 100vh; }
        /* Sidebar Navigation */
        .sidebar {
            width: 260px;
            background-color: #111827; /* Dark background */
            color: #d1d5db;
            display: flex;
            flex-direction: column;
            padding: 20px;
            flex-shrink: 0;
        }
        .sidebar-header { text-align: center; margin-bottom: 40px; }
        .sidebar-header h2 { color: #fff; font-weight: 700; }
        .sidebar-nav ul { list-style: none; padding: 0; margin: 0; }
        .sidebar-nav li { margin-bottom: 10px; }
        .sidebar-nav a {
            display: flex;
            align-items: center;
            padding: 12px 15px;
            border-radius: 8px;
            text-decoration: none;
            color: #d1d5db;
            font-weight: 500;
            transition: background-color 0.3s ease, color 0.3s ease;
        }
        .sidebar-nav a:hover { background-color: #374151; color: #fff; }
        .sidebar-nav a.active { background-color: var(--primary-color); color: #fff; }
        .sidebar-nav a svg { width: 24px; height: 24px; margin-right: 15px;}
        .sidebar-footer { margin-top: auto; text-align: center; }
        .user-info { display: flex; align-items: center; gap: 10px; padding: 15px; background-color: #1f2937; border-radius: 8px; }
        .user-info span { color: #fff; }
        .logout-button {
            display: block; width: 100%; margin-top: 15px; padding: 10px;
            border-radius: 8px; text-decoration: none; color: #fca5a5; background-color: #991b1b;
            font-weight: 500; transition: background-color 0.3s ease;
        }
        .logout-button:hover { background-color: #b91c1c; color: #fff; }
        /* Main Content Area */
        .main-content {
            flex-grow: 1;
            padding: 40px;
            overflow-y: auto;
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .card {
            background-color: #fff; padding: 40px; border-radius: var(--border-radius); box-shadow: var(--shadow);
            text-align: center; max-width: 500px; width: 100%; transition: all 0.3s ease;
            max-height: calc(100vh - 80px); overflow-y: auto;
        }
        h1 { font-weight: 600; margin-top: 0; margin-bottom: 10px; }
        p.subtitle { color: var(--dark-gray); margin-bottom: 30px; }
        /* Form & Result Styles (dari kode lama, sedikit penyesuaian) */
        .upload-area {
            border: 2px dashed #dee2e6; padding: 30px; border-radius: var(--border-radius);
            cursor: pointer; transition: all 0.3s ease; display: flex; flex-direction: column;
            align-items: center; justify-content: center;
        }
        .upload-area:hover { border-color: var(--primary-color); background-color: #f8f9fa; }
        input[type="file"] { display: none; }
        .upload-icon { width: 50px; height: 50px; color: var(--primary-color); margin-bottom: 15px; }
        .upload-text { font-weight: 500; color: var(--primary-color); }
        #file-name { margin-top: 10px; font-size: 0.9em; color: var(--dark-gray); }
        button[type="submit"] {
            background: linear-gradient(45deg, #0d6efd, #0dcaf0); color: white; padding: 12px 30px;
            border: none; border-radius: 50px; cursor: pointer; font-size: 16px;
            font-weight: 500; margin-top: 20px; transition: all 0.3s ease;
            box-shadow: 0 4px 15px rgba(13, 110, 253, 0.4); display: block; width: 100%;
        }
        .result-container { margin-top: 30px; animation: fadeIn 0.5s ease; }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        .result-container img { max-width: 100%; height: auto; border-radius: var(--border-radius); margin-bottom: 20px; box-shadow: var(--shadow); }
        .prediction-box {
            color: white; padding: 15px; border-radius: var(--border-radius);
            font-size: 1.2em; font-weight: 500;
        }
        .prediction-box.known { background-color: var(--success-color); }
        .prediction-box.unknown { background-color: var(--warning-color); color: var(--text-color); }
        .prediction-box.error { background-color: var(--danger-color); }
        .loader {
            border: 5px solid #f3f3f3; border-top: 5px solid var(--primary-color); border-radius: 50%;
            width: 40px; height: 40px; animation: spin 1s linear infinite; margin: 20px auto 0; display: none;
        }
        @keyframes spin { 0% { transform: rotate(0deg); } 100% { transform: rotate(360deg); } }
    </style>
</head>
<body>
    <div class="app-container">
        <nav class="sidebar">
            <div class="sidebar-header">
                <h2>Deteksi Wajah</h2>
            </div>
            <ul class="sidebar-nav">
                <li>
                    <a href="app.php" class="active">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M6.827 6.175A2.31 2.31 0 015.186 7.23c-.38.054-.757.112-1.134.175C2.999 7.58 2.25 8.507 2.25 9.574V18a2.25 2.25 0 002.25 2.25h13.5A2.25 2.25 0 0021.75 18V9.574c0-1.067-.75-1.994-1.802-2.169a47.865 47.865 0 00-1.134-.175 2.31 2.31 0 01-1.64-1.055l-.822-1.316a2.192 2.192 0 00-1.736-1.039 48.774 48.774 0 00-5.232 0 2.192 2.192 0 00-1.736 1.039l-.821 1.316z" /><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 12.75a4.5 4.5 0 11-9 0 4.5 4.5 0 019 0zM18.75 10.5h.008v.008h-.008V10.5z" /></svg>
                        <span>Deteksi Wajah</span>
                    </a>
                </li>
                <li>
                    <a href="kelola_dataset.php">
                        <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M20.25 6.375c0 2.278-3.694 4.125-8.25 4.125S3.75 8.653 3.75 6.375m16.5 0c0-2.278-3.694-4.125-8.25-4.125S3.75 4.097 3.75 6.375m16.5 0v11.25c0 2.278-3.694 4.125-8.25 4.125s-8.25-1.847-8.25-4.125V6.375" /></svg>
                        <span>Kelola Dataset</span>
                    </a>
                </li>
            </ul>
            <div class="sidebar-footer">
                <div class="user-info">
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" style="width:24px; height:24px;"><path stroke-linecap="round" stroke-linejoin="round" d="M17.982 18.725A7.488 7.488 0 0012 15.75a7.488 7.488 0 00-5.982 2.975m11.963 0a9 9 0 10-11.963 0m11.963 0A8.966 8.966 0 0112 21a8.966 8.966 0 01-5.982-2.275M15 9.75a3 3 0 11-6 0 3 3 0 016 0z" /></svg>
                    <span>Halo, <strong><?php echo isset($_SESSION['username']) ? htmlspecialchars($_SESSION['username']) : 'Admin'; ?></strong></span>
                </div>
                <a href="logout.php" class="logout-button">Logout</a>
            </div>
        </nav>

        <main class="main-content">
            <div class="card">
                <h1>Sistem Pengenalan Wajah</h1>
                <p class="subtitle">Unggah foto untuk mengetahui identitas di dalamnya.</p>
                
                <form id="upload-form" action="app.php" method="post" enctype="multipart/form-data">
                    <label for="gambarWajah" class="upload-area">
                        <svg class="upload-icon" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 005.25 21h13.5A2.25 2.25 0 0021 18.75V16.5m-13.5-9L12 3m0 0l4.5 4.5M12 3v13.5" /></svg>
                        <span class="upload-text">Pilih atau Seret Gambar</span>
                        <span id="file-name">Belum ada file yang dipilih</span>
                    </label>
                    <input type="file" name="gambarWajah" id="gambarWajah" accept="image/png, image/jpeg, image/jpg" required onchange="updateFileName(this)">
                    <button type="submit" id="submit-button">Deteksi Wajah</button>
                    <div class="loader" id="loader"></div>
                </form>

                <?php if (!empty($error_message)): ?>
                    <div class="result-container">
                        <div class="prediction-box error"><?php echo htmlspecialchars($error_message); ?></div>
                    </div>
                <?php endif; ?>

                <?php if (!empty($prediction_result)): ?>
                    <div class="result-container">
                        <img src="<?php echo htmlspecialchars($uploaded_image_path); ?>" alt="Gambar yang dideteksi">

                        <div class="prediction-box <?php echo $is_known ? 'known' : 'unknown'; ?>">
                            Nama: <?php echo htmlspecialchars($full_name); ?>
                        </div>

                        <br> <div class="prediction-box <?php echo $is_known ? 'known' : 'unknown'; ?>">
                            NPP: <?php echo htmlspecialchars($npp); ?>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </main>
    </div>

    <script>
        function updateFileName(input) {
            const fileName = input.files[0] ? input.files[0].name : "Belum ada file yang dipilih";
            document.getElementById('file-name').textContent = fileName;
        }
        const uploadForm = document.getElementById('upload-form');
        const submitButton = document.getElementById('submit-button');
        const loader = document.getElementById('loader');
        uploadForm.addEventListener('submit', function() {
            if (uploadForm.checkValidity()) {
                submitButton.style.display = 'none';
                loader.style.display = 'block';
            }
        });
    </script>
</body>
</html>
