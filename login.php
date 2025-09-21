<?php
// login.php (Versi Database)
session_start();

// Jika pengguna sudah login, alihkan ke halaman aplikasi
if (isset($_SESSION['loggedin']) && $_SESSION['loggedin'] === true) {
    header("Location: app.php");
    exit;
}

require_once 'database.php'; // Muat koneksi database

$login_error = '';

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $password = trim($_POST['password']);

    // Siapkan statement SQL untuk mencegah SQL Injection
    // Mengubah "username" menjadi "nama" dan "password" menjadi "npp"
    $sql = "SELECT id, nama, npp FROM users WHERE nama = ?";

    if ($stmt = $conn->prepare($sql)) {
        // 🔥 Bind parameter dulu
        $stmt->bind_param("s", $username); // "s" = string

        if ($stmt->execute()) {
            // Simpan hasil
            $stmt->store_result();
            // Cek jika username ada, lalu verifikasi password
            if ($stmt->num_rows == 1) {
                
                // Bind hasil ke variabel
                $stmt->bind_result($id, $fetched_nama, $fetched_npp);
            if ($stmt->fetch()) {
    // Ubah password input user jadi md5
    $input_password_md5 = md5($password);

    // Membandingkan password yang di-md5-kan
    if ($input_password_md5 === $fetched_npp) {
        // Password benar, mulai session baru
        session_start();

        $_SESSION["loggedin"] = true;
        $_SESSION["id"] = $id;
        $_SESSION["nama"] = $fetched_nama;

        header("location: app.php");
        exit;
    } else {
        $login_error = "Username atau password salah.";
    }
}
            } else {
                // Username tidak ditemukan
                $login_error = "Username atau password salah.";
            }
        } else {
            $login_error = "Terjadi kesalahan. Silakan coba lagi.";
        }
        $stmt->close();
    } else {
        $login_error = "Terjadi kesalahan. Silakan coba lagi.";
    }
}

$conn->close();
?>


<!DOCTYPE html>
<html lang="id">
<head>
    <!-- ... (Bagian <head> Anda sama seperti sebelumnya) ... -->
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login - Sistem Deteksi Wajah</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        /* ... (CSS Anda sama seperti sebelumnya) ... */
        html, body {
            height: 100%;
            margin: 0;
            padding: 0;
            overflow: hidden;
            font-family: 'Poppins', sans-serif;
            background-color: #f8f9fa;
        }
        body {
            display: flex;
            justify-content: center;
            align-items: center;
        }
        .login-card {
            background-color: #fff;
            padding: 40px;
            border-radius: 12px;
            box-shadow: 0 8px 25px rgba(0,0,0,0.1);
            text-align: center;
            max-width: 400px;
            width: 100%;
        }
        h1 {
            font-weight: 600;
            margin-bottom: 30px;
        }
        .form-group {
            margin-bottom: 20px;
            text-align: left;
        }
        .form-group label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #495057;
        }
        .form-group input {
            width: 100%;
            padding: 12px;
            border: 1px solid #ced4da;
            border-radius: 8px;
            font-size: 16px;
            box-sizing: border-box;
        }
        .form-group input:focus {
            outline: none;
            border-color: #0d6efd;
            box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.25);
        }
        button[type="submit"] {
            background: linear-gradient(45deg, #0d6efd, #0dcaf0);
            color: white;
            padding: 12px 30px;
            border: none;
            border-radius: 50px;
            cursor: pointer;
            font-size: 16px;
            font-weight: 500;
            margin-top: 10px;
            transition: all 0.3s ease;
            width: 100%;
        }
        .error-message {
            color: #dc3545;
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            padding: 10px;
            border-radius: 8px;
            margin-top: 20px;
        }
    </style>
</head>
<body>
    <div class="login-card">
        <h1>Selamat Datang</h1>
        <form action="login.php" method="post">
            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" name="username" id="username" required>
            </div>
            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" name="password" id="password" required>
            </div>
            <button type="submit">Login</button>
        </form>
        <?php if (!empty($login_error)): ?>
            <p class="error-message"><?php echo $login_error; ?></p>
        <?php endif; ?>
    </div>
</body>
</html>
