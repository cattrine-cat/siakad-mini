<?php
session_start();
require __DIR__ . '/config.php';
require __DIR__ . '/vendor/autoload.php';

use Aws\S3\S3Client;

mysqli_report(MYSQLI_REPORT_OFF);
$db = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
if ($db->connect_error) {
    die('Koneksi database gagal: ' . htmlspecialchars($db->connect_error));
}
$db->query('CREATE TABLE IF NOT EXISTS mahasiswa (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nim VARCHAR(20) NOT NULL,
    nama VARCHAR(100) NOT NULL,
    prodi VARCHAR(50),
    nilai INT DEFAULT 0,
    foto VARCHAR(200)
)');

$s3 = new S3Client(['version' => 'latest', 'region' => AWS_REGION]);
$pesan = '';

function h($t) {
    return htmlspecialchars((string)$t, ENT_QUOTES, 'UTF-8');
}

function url_foto($s3, $key) {
    if (!$key) return '';
    try {
        $cmd = $s3->getCommand('GetObject', ['Bucket' => S3_BUCKET, 'Key' => $key]);
        return (string)$s3->createPresignedRequest($cmd, '+10 minutes')->getUri();
    } catch (Exception $e) {
        return '';
    }
}

// Login dan logout
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}
if (isset($_POST['login'])) {
    if ($_POST['user'] === 'admin' && $_POST['pass'] === 'admin123') {
        $_SESSION['ok'] = true;
    } else {
        $pesan = 'Username atau password salah';
    }
}
if (empty($_SESSION['ok'])) { ?>
<!DOCTYPE html>
<html><head><meta charset='utf-8'><title>SIAKAD Mini - Login</title></head>
<body style='font-family:sans-serif;max-width:320px;margin:60px auto'>
<h2>SIAKAD Mini</h2>
<p style='color:red'><?= h($pesan) ?></p>
<form method='post'>
  <p>Username<br><input name='user'></p>
  <p>Password<br><input name='pass' type='password'></p>
  <button name='login' value='1'>Masuk</button>
</form>
</body></html>
<?php exit; }

// Simpan (tambah atau ubah)
if (isset($_POST['simpan'])) {
    $id    = (int)($_POST['id'] ?? 0);
    $nim   = trim($_POST['nim']);
    $nama  = trim($_POST['nama']);
    $prodi = trim($_POST['prodi']);
    $nilai = (int)$_POST['nilai'];
    $foto  = $_POST['foto_lama'] ?? '';

    if (!empty($_FILES['foto']['tmp_name']) && $_FILES['foto']['error'] === 0) {
        $ext = strtolower(pathinfo($_FILES['foto']['name'], PATHINFO_EXTENSION));
        if (in_array($ext, ['jpg', 'jpeg', 'png'])) {
            $foto = 'foto/' . uniqid() . '.' . $ext;
            try {
                $s3->putObject([
                    'Bucket'     => S3_BUCKET,
                    'Key'        => $foto,
                    'SourceFile' => $_FILES['foto']['tmp_name'],
                ]);
            } catch (Exception $e) {
                die('Upload ke S3 gagal: ' . h($e->getMessage()));
            }
        }
    }
    if ($id > 0) {
        $st = $db->prepare('UPDATE mahasiswa SET nim=?, nama=?, prodi=?, nilai=?, foto=? WHERE id=?');
        $st->bind_param('sssisi', $nim, $nama, $prodi, $nilai, $foto, $id);
    } else {
        $st = $db->prepare('INSERT INTO mahasiswa (nim, nama, prodi, nilai, foto) VALUES (?, ?, ?, ?, ?)');
        $st->bind_param('sssis', $nim, $nama, $prodi, $nilai, $foto);
    }
    $st->execute();
    header('Location: index.php');
    exit;
}

// Hapus
if (isset($_GET['hapus'])) {
    $id = (int)$_GET['hapus'];
    $st = $db->prepare('DELETE FROM mahasiswa WHERE id=?');
    $st->bind_param('i', $id);
    $st->execute();
    header('Location: index.php');
    exit;
}

// Data untuk form ubah
$edit = ['id' => 0, 'nim' => '', 'nama' => '', 'prodi' => '', 'nilai' => 0, 'foto' => ''];
if (isset($_GET['edit'])) {
    $id = (int)$_GET['edit'];
    $st = $db->prepare('SELECT id, nim, nama, prodi, nilai, foto FROM mahasiswa WHERE id=?');
    $st->bind_param('i', $id);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    if ($row) { $edit = $row; }
}
$data = $db->query('SELECT * FROM mahasiswa ORDER BY id DESC');
?>
<!DOCTYPE html>
<html><head><meta charset='utf-8'><title>SIAKAD Mini</title>
<style>body{font-family:sans-serif;max-width:900px;margin:30px auto} table{border-collapse:collapse;width:100%} td,th{border:1px solid #ccc;padding:6px;text-align:left} img{width:60px}</style></head>
<body>
<h2>SIAKAD Mini <small><a href='?logout=1'>Keluar</a></small></h2>
<h3><?= $edit['id'] ? 'Ubah' : 'Tambah' ?> Mahasiswa</h3>
<form method='post' enctype='multipart/form-data'>
  <input type='hidden' name='id' value='<?= h($edit['id']) ?>'>
  <input type='hidden' name='foto_lama' value='<?= h($edit['foto']) ?>'>
  <p>NIM <input name='nim' required value='<?= h($edit['nim']) ?>'></p>
  <p>Nama <input name='nama' required value='<?= h($edit['nama']) ?>'></p>
  <p>Prodi <input name='prodi' value='<?= h($edit['prodi']) ?>'></p>
  <p>Nilai <input name='nilai' type='number' min='0' max='100' value='<?= h($edit['nilai']) ?>'></p>
  <p>Foto (jpg atau png, maks 2 MB) <input type='file' name='foto'></p>
  <button name='simpan' value='1'>Simpan</button>
</form>
<h3>Daftar Mahasiswa</h3>
<table>
<tr><th>Foto</th><th>NIM</th><th>Nama</th><th>Prodi</th><th>Nilai</th><th>Aksi</th></tr>
<?php while ($m = $data->fetch_assoc()) { $u = url_foto($s3, $m['foto']); ?>
<tr>
  <td><?php if ($u) { ?><img src='<?= h($u) ?>'><?php } ?></td>
  <td><?= h($m['nim']) ?></td>
  <td><?= h($m['nama']) ?></td>
  <td><?= h($m['prodi']) ?></td>
  <td><?= h($m['nilai']) ?></td>
  <td><a href='?edit=<?= (int)$m['id'] ?>'>Ubah</a> | <a href='?hapus=<?= (int)$m['id'] ?>' onclick="return confirm('Hapus data ini?')">Hapus</a></td>
</tr>
<?php } ?>
</table>
</body></html>
