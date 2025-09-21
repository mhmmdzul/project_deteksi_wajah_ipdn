<?php
// Logika PHP Anda yang telah diperbaiki.
$prediction_result = '';
$uploaded_image_path = '';
$error_message = '';
$is_known = false;

// Inisialisasi variabel untuk nama lengkap dan NPP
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
                
                // Cari data NPP dan nama lengkap di file JSON
                if (isset($user_data[$prediction_result])) {
                    $full_name = $user_data[$prediction_result]['full_name'];
                    $npp = $user_data[$prediction_result]['npp'];
                } else {
                    // Jika nama terdeteksi tetapi tidak ada di JSON
                    $full_name = htmlspecialchars($prediction_result);
                    $npp = "Data tidak ditemukan";
                }
            } else {
                $full_name = "Tidak Dikenali";
                $npp = "Tidak Dikenali";
            }
        } else {
            $error_message = "Maaf, terjadi error saat mengupload file Anda.";
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sistem Deteksi Wajah</title>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        *, *::before, *::after { box-sizing: border-box; }
        html, body {
            margin: 0; padding: 0;
            font-family: 'Poppins', sans-serif;
            height: 100%; width: 100%;
            background: linear-gradient(135deg, #0d6efd, #20c997);
            color: #212529;
            overflow-x: hidden;
        }
        .container {
            max-width: 1000px;
            margin: auto;
            padding: 40px 20px;
        }
        .card {
            background: #fff;
            border-radius: 16px;
            padding: 40px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
            text-align: center;
            width: 100%;
        }
        h1 {
            font-weight: 600;
            margin-bottom: 10px;
            color: #0d6efd;
        }
        p { color: #6c757d; margin-bottom: 30px; }
        /* Upload Area */
        .upload-area {
            border: 2px dashed #ced4da; padding: 30px; border-radius: 12px;
            cursor: pointer; transition: all 0.3s ease; margin-bottom: 20px;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            gap: 8px; text-align: center;
        }
        .upload-area:hover, .upload-area.dragover { border-color: #0d6efd; background-color: #f1f7ff; }
        input[type="file"] { display: none; }
        .upload-icon { width: 50px; height: 50px; fill: #0d6efd; margin-bottom: 10px; }
        .upload-text { font-weight: 500; color: #0d6efd; font-size: 16px; }
        #file-name { font-size: 14px; color: #6c757d; }
        button[type="submit"] {
            background: linear-gradient(45deg, #0d6efd, #0dcaf0); color: white; padding: 12px 30px;
            border: none; border-radius: 50px; cursor: pointer; font-size: 16px; font-weight: 500;
            margin-top: 10px; width: 100%; transition: 0.3s;
        }
        button[type="submit"]:hover { transform: translateY(-2px); box-shadow: 0 6px 20px rgba(13, 110, 253, 0.4); }
        /* ================== STYLE UNTUK MODAL (POPUP) ================== */
        .modal {
            display: none; /* Tersembunyi secara default */
            position: fixed;
            z-index: 1000;
            left: 0; top: 0;
            width: 100%; height: 100%;
            overflow: auto;
            background-color: rgba(0, 0, 0, 0.6);
            display: flex; /* Menggunakan flexbox untuk memusatkan konten */
            justify-content: center;
            align-items: center;
        }
        .modal-content {
            background-color: #fff;
            margin: auto;
            padding: 30px;
            border-radius: 16px;
            box-shadow: 0 8px 40px rgba(0,0,0,0.2);
            width: 90%;
            max-width: 500px;
            position: relative;
            animation: fadeIn 0.4s;
        }
        @keyframes fadeIn { from { opacity: 0; transform: scale(0.95); } to { opacity: 1; transform: scale(1); } }
        .close-button {
            color: #aaa;
            position: absolute;
            top: 15px;
            right: 20px;
            font-size: 28px;
            font-weight: bold;
            cursor: pointer;
        }
        .close-button:hover, .close-button:focus { color: black; }
        /* Hasil di dalam Modal */
        .result-container { margin-top: 0; }
        .result-container img {
            max-width: 100%;
            border-radius: 12px;
            margin-bottom: 20px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }
        .prediction-box {
            padding: 15px; border-radius: 10px; font-size: 1.1em;
            font-weight: 500; color: #fff;
        }
        .prediction-box.known { background: #198754; }
        .prediction-box.unknown { background: #ffc107; color: #000; }
        .prediction-box.error { background: #dc3545; }
    </style>
</head>
<body>
    <div class="container">
        <div class="card">
            <h1>Sistem Pengenalan Wajah</h1>
            <p>Unggah foto untuk mengetahui identitas di dalamnya.</p>
            <form action="index.php" method="post" enctype="multipart/form-data">
                <label for="gambarWajah" class="upload-area" id="uploadArea">
                    <svg class="upload-icon" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24"><path d="M19.35 10.04C18.67 6.59 15.64 4 12 4 9.11 4 6.6 5.64 5.35 8.04 2.34 8.36 0 10.91 0 14c0 3.31 2.69 6 6 6h13c2.76 0 5-2.24 5-5 0-2.64-2.05-4.78-4.65-4.96zM12 13v4h-2v-4H7l5-5 5 5h-3z"/></svg>
                    <span class="upload-text">Klik atau Seret Gambar ke Sini</span>
                    <span id="file-name">Belum ada file yang dipilih</span>
                </label>
                <input type="file" name="gambarWajah" id="gambarWajah" accept="image/png, image/jpeg, image/jpg" required>
                <button type="submit">Deteksi Wajah</button>
            </form>
        </div>
    </div>
    <div id="resultModal" class="modal" style="display: <?php echo (!empty($prediction_result) || !empty($error_message)) ? 'flex' : 'none'; ?>;">
        <div class="modal-content">
            <span class="close-button">&times;</span>
            <?php if (!empty($error_message)): ?>
                <div class="result-container">
                    <div class="prediction-box error">
                        <?= htmlspecialchars($error_message); ?>
                    </div>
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
    </div>
    <script>
        // --- Skrip untuk Drag & Drop (tetap sama) ---
        const inputFile = document.getElementById("gambarWajah");
        const fileName = document.getElementById("file-name");
        const uploadArea = document.getElementById("uploadArea");
        inputFile.addEventListener("change", () => {
            fileName.textContent = inputFile.files.length > 0 ? inputFile.files[0].name : "Belum ada file yang dipilih";
        });
        uploadArea.addEventListener("dragover", (e) => { e.preventDefault(); uploadArea.classList.add("dragover"); });
        uploadArea.addEventListener("dragleave", () => { uploadArea.classList.remove("dragover"); });
        uploadArea.addEventListener("drop", (e) => {
            e.preventDefault();
            uploadArea.classList.remove("dragover");
            const files = e.dataTransfer.files;
            if (files.length > 0) {
                inputFile.files = files;
                fileName.textContent = files[0].name;
            }
        });
        // ================== SKRIP BARU UNTUK MENGONTROL MODAL ==================
        const modal = document.getElementById('resultModal');
        const closeBtn = document.querySelector('.close-button');
        // Fungsi untuk menutup modal
        function closeModal() {
            modal.style.display = 'none';
        }
        // Menutup modal saat tombol 'x' diklik
        if (closeBtn) {
            closeBtn.onclick = closeModal;
        }
        // Menutup modal saat mengklik di luar area konten modal (di overlay)
        window.onclick = function(event) {
            if (event.target == modal) {
                closeModal();
            }
        }
        // Menutup modal saat menekan tombol Escape
        document.addEventListener('keydown', function(event) {
            if (event.key === "Escape") {
                closeModal();
            }
        });
    </script>
</body>
</html>