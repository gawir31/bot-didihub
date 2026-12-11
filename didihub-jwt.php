#!/usr/bin/env php
<?php
// DIDIHUB - BOT GABUNGAN: WinGo + X50 + Dice + Dragon Tiger + 5D + HiLo (satu file)
// =======================================================
// Satu file untuk enam game DIDIHUB, pakai config.json yang sama.
// Pas dibuka, bot menanyakan game dulu, lalu mode + strategi +
// nominal + Martingale seperti biasa.
//
// API (dari tangkapan request asli + analisa file JS situs):
//   WinGo : https://ddh32.com/api/main
//           GET  /lottery/curRound?type=3 (30 detik; type 2 = 1 mnt,
//                type 1 = 3 mnt), GET /lottery/rounds, POST /lottery/bet
//           body {betAmount, betNumber, roundId, period, gameId:3,
//                 balanceType:"gold"}; betNumber 20 = SMALL, 21 = BIG.
//           Saldo: /user/info -> gold. Minimal bet 1000 koin.
//   X50   : https://didihub.com/api/main
//           GET  /multi/roulette/129/{curRound, stuff, total}
//           (data X50 memakai awalan /multi/roulette/, BUKAN /multi/x50/
//           — yang itu 404; hanya bet/order/bets yang /multi/x50/)
//           POST /multi/x50/129/bet
//           body {roundId, balanceType:"diamond",
//                 bets:[{betAmount, betStuffInBoxId}]}
//           Warna: blue 2x (id 2857), red 3x (2856), green 5x (2855),
//           gold 50x (2854). Saldo: /user/info -> diamond (saldo TO)
//           + gold. Server mengambil diamond dulu, kekurangannya
//           dari gold — sama seperti web (dialog taruhan di situs
//           menghitung bagian diamond + gold, dan tombol taruhan
//           tetap aktif walau diamond 0). Bot berhenti hanya kalau
//           diamond + gold sudah tidak cukup untuk taruhan.
//           Riwayat dari /total (200 hasil, terbaru dulu); hasil baru
//           dideteksi dari pergeseran daftar.
//   Dice  : https://didihub.com/api/main
//           GET  /multi/dice/130/{curRound, stuff, total}
//           POST /multi/dice/130/bet
//           body {roundId, bets:[{betAmount, betSymbol}]}
//           betSymbol = muka dadu 1-6 (angka). TIDAK ADA balanceType
//           di body — server memakai diamond secara default,
//           kekurangannya dari gold (sama seperti X50 di atas).
//           Satu hasil = TIGA dadu ("5,1,3"); taruhan menang kalau
//           muka yang ditebak muncul di salah satu dari 3 dadu itu.
//           Ronde 15 detik. Riwayat dari /total seperti X50.
//   Dragon Tiger : https://didihub.com/api/main (gameId 134, rute /dt)
//           GET  /multi/td/134/{curRound, rounds, stuff, total}
//           POST /multi/td/134/bet
//           body {roundId, balanceType:"diamond",
//                 bets:[{betAmount, betSymbol:"bet0"|"bet1"|"bet2"}]}
//           bet0 = Dragon 2x, bet1 = Tiger 2x, bet2 = Tie 9x.
//           Satu hasil = DUA kartu (naga + harimau); kartu lebih
//           besar menang, sama = seri. Saldo diamond + gold seperti
//           X50/Dice. Riwayat dari /total seperti X50.
//           Format nama hasil di /total (tertangkap 9 Des 2026):
//           "club-7,club-4" — suit-rank, dipisah koma; kartu
//           pertama = Naga, kedua = Harimau. Durasi ronde dari
//           curRound (belum tertangkap, kemungkinan 30 detik).
//   5D Lotre : https://didihub.com/api/main (gameId 131/132/133,
//           rute /5d; 131 = Super Cepat 30 detik, 132 = Cepat
//           1 menit, 133 = Standar 3 menit)
//           GET  /multi/5d/{131,132,133}/{curRound, rounds, total}
//           POST /multi/5d/{131,132,133}/bet
//           body {roundId, balanceType:"gold", period, gameId,
//                 bets:[{betAmount, betSymbol:"TAB#bet<N>"}]}
//           Tab 5 = SUM, tab 0-4 = posisi A-E. N = 13 High
//           (sum 23-45), 12 Low (sum 0-22), 11 Odd, 10 Even
//           (ganjil/genap dari sum di SUM, dari angka posisi di
//           A-E); semua 2x. Satu hasil = LIMA angka ("9,1,7,2,3"),
//           sum = jumlah kelimanya.
//           Daftar stuffNames di /total urutannya TERLAMA dulu
//           (situs membaliknya jadi terbaru dulu) — bot membalik
//           juga. Saldo diamond + gold (diamond dulu, seperti
//           semua game DIDIHUB). Minimal bet 1000.
//   HiLo  : https://didihub.com/api/main (gameId 127, rute /hilo)
//           GET  /multi/roulette/127/{curRound, rounds, stuff, total}
//           (data HiLo memakai awalan /multi/roulette/, BUKAN
//           /multi/hilo/ — yang itu 404; hanya bet/order/bets
//           yang /multi/hilo/ — sama seperti X50)
//           POST /multi/hilo/127/bet
//           body {roundId, balanceType:"gold", period, gameId:127,
//                 bets:[{betAmount, betStuffInBoxId, stuffName}]}
//           Pilihan: RED 2x, BLACK 2x, J,Q,K,A 3x
//           (2~9 1.5x dihapus v2.4.5 atas permintaan user;
//           juga JOKER 24x, K,A 6x, A 12x — tidak dipakai bot).
//           Satu hasil = SATU kartu ("hearts-4" merah,
//           "spades-Q" hitam, "JOKER"). Warna: hearts/diamonds
//           merah, spades/clubs hitam. Riwayat dari /total
//           (terbaru dulu, seperti X50). Durasi ronde dari curRound.
//           Saldo diamond + gold (diamond dulu, seperti game lain).
//           Data endpoint diperbaiki 11 Des 2026: /multi/hilo/127
//           ternyata 404 — store module HiLo (Bt) di app bundle
//           memanggil /multi/roulette/127/ untuk data, persis
//           seperti X50. Taruhan HiLo BELUM teruji live.
//   Auth (keenam game): header user_token = isi cookie
//   luck_main_token (JWT). TIDAK ADA signature. Token berlaku
//   sekitar 24 jam, TIDAK ADA refresh — kalau token mati (HTTP 401
//   atau HTTP 200 + errCode), bot login ulang pakai email + sandi
//   yang tersimpan di config.json; kalau gagal baru berhenti.
//   Login: POST /user/email/login, body {email, password}.
//
// TARUHAN VIRTUAL DI BAWAH MINIMUM (baru):
//   Server DIDIHUB menolak taruhan di bawah 1000 ("lottery bet
//   amount below min"). Supaya bot tetap jalan dengan nominal kecil
//   (misal 100), taruhan yang masih di bawah 1000 TIDAK dikirim ke
//   server — bot hanya mencatatnya sebagai taruhan VIRTUAL, lalu
//   tetap menunggu hasil, menilai prediksi, dan streak kalah tetap
//   bertambah. Dengan Martingale, taruhan naik tiap kalah (misal
//   100 -> 150 -> 225 -> 338 -> 506 -> 759 -> 1139) sampai
//   mencapai >= 1000, dan saat itulah taruhan betulan dikirim.
//   Jadi bot tidak pernah berhenti/mengulang karena "below min".
//   Catatan: kalau Martingale MATI dan nominal di bawah 1000,
//   taruhan akan selalu virtual (tidak pernah betulan) — itu
//   wajar, karena server tidak menerima di bawah 1000.
//
// PREDIKSI (strategi sama untuk ketiga game):
//   - "reversal": streak 3x+ memprediksi berbalik; kalau tidak ada
//     streak panjang, ikut mayoritas.
//   - "trend": selalu ikut mayoritas.
//   - "follow": streak 2x+ ikut streak itu; kalau tidak ada, ikut
//     mayoritas.
//   - "adaptive" (bawaan): backtest reversal vs trend vs follow
//     di 15 ronde terakhir, pakai yang akurasinya lebih bagus saat
//     ini; kalau seri, follow didahulukan supaya streak panjang
//     langsung diikuti.
//   - "random": acak.
//   Jujur saja: ketiga game ini RNG, tiap ronde independen —
//   prediksi dari riwayat TIDAK mengubah peluang dan tidak
//   menjamin menang. Yang bot lakukan hanya mengikuti pola riwayat.
//
// Jalankan: php didihub-jwt.php — menu: game, mode, strategi,
//   nominal, Martingale (pengali + batas level). Tekan Enter saja
//   untuk pakai yang disarankan (WinGo? tidak — game harus dipilih;
//   mode prediksi + adaptive). Pilihan menu hanya berlaku untuk
//   jalan bot kali ini; config.json tidak diubah.
// Berhenti: Ctrl+C

// Waktu server adalah WIB. PHP di Termux default-nya UTC, jadi
// tanpa baris ini timer hitung mundur akan meleset 7 jam.
date_default_timezone_set('Asia/Jakarta');

// ---------- VERSI + SERVER UTAMA (update & lisensi) ----------
// Kamu adalah server utama: isi tiga URL ini sekali dengan alamat
// RAW file di GitHub/hosting kamu, lalu bagikan file ini. Temanmu
// cukup menjalankan bot — update & lisensi jalan sendiri dari URL
// ini. Kalau masih kosong, pengecekan dilewati (mode penyiapan).
//   URL_VERSI   -> versi.json  (versi terbaru + catatan)
//   URL_UPDATE  -> didihub-jwt.php (file bot terbaru)
//   URL_LISENSI -> lisensi.json (daftar kunci + masa aktif)
// Perintah update di Termux temanmu: php didihub-jwt.php update
$VERSI_BOT = '2.5.6';
define('URL_VERSI', 'https://raw.githubusercontent.com/gawir31/bot-didihub/main/versi.json');
define('URL_UPDATE', 'https://raw.githubusercontent.com/gawir31/bot-didihub/main/didihub-jwt.php');
define('URL_LISENSI', 'https://raw.githubusercontent.com/gawir31/bot-didihub/main/lisensi.json');
// Link daftar DIDIHUB pakai referral GAWIR (dipakai kalau pengguna
// memilih "Daftar DIDIHUB" saat bot meminta login).
define('URL_DAFTAR_DIDIHUB', 'https://ddh32.com/register?spreadCode=75Y6W');
// Telegram admin bot (dipakai kalau pengguna memilih "Hubungi admin"
// saat bot meminta kunci lisensi, dan di pesan lisensi habis/tidak dikenal).
define('URL_ADMIN_TELEGRAM', 'https://t.me/oooGAWIRooo');
// Server lisensi + pembayaran (punya kamu, folder server/).
// Kalau masih kosong, menu BELI LISENSI tidak tampil dan lisensi
// dicek ke GitHub (URL_LISENSI) seperti biasa. Isi dengan alamat
// dasar server kamu setelah backend dipasang, contoh:
// https://bot.gawir.my.id
define('URL_SERVER_LISENSI', '');
// Paket lisensi (HARUS sama dengan $paket di server/config.php).
// Harga di server yang dipakai membuat transaksi; label di sini
// hanya untuk tampilan menu. Kunci = nomor menu (3/4/5).
define('PAKET_LISENSI', [
    '3' => ['harga' => 10000, 'hari' => 1, 'label' => '10K (1 hari)'],
    '4' => ['harga' => 25000, 'hari' => 3, 'label' => '25K (3 hari)'],
    '5' => ['harga' => 50000, 'hari' => 7, 'label' => '50K (7 hari)'],
]);

// Status lisensi singkat untuk baris info di bawah logo (diisi
// cekLisensi() setelah kunci diperiksa).
$infoLisensi = '';

// Mulai baru: bersihkan layar DAN riwayat layar (scrollback)
// supaya output dari jalan sebelumnya tidak tersisa.
echo "\033[3J";
tampilBanner();

$cfgPath = __DIR__ . '/config.json';
if (!file_exists($cfgPath)) {
    // Teman yang baru menerima file ini belum punya config.json:
    // buatkan dari default, lalu bot akan minta kunci lisensi
    // (kalau server diatur) dan email + sandi DIDIHUB saat login.
    // Tidak perlu menyalin config.example.json manual.
    $cfgAwal = [
        'user_token' => '',
        'email' => '',
        'password' => '',
        'mode' => 'predict_only',
        'strategy' => 'adaptive',
        'nominal' => 1000,
        'type' => 3,
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:164.0) Gecko/20100101 Firefox/164.0',
        'lisensi_key' => '',
    ];
    file_put_contents($cfgPath, json_encode($cfgAwal, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    echo "config.json dibuat dari default. Lanjutkan...\n";
}
$cfg = json_decode(file_get_contents($cfgPath), true);
if (!is_array($cfg)) { echo "config.json rusak (bukan JSON yang valid).\n"; exit(1); }

$userToken = (string)($cfg['user_token'] ?? '');
$nominal   = (int)($cfg['nominal'] ?? 1000);
$strategy  = (string)($cfg['strategy'] ?? 'reversal');
$mode      = (string)($cfg['mode'] ?? 'predict_only');
$type      = (int)($cfg['type'] ?? 3); // WinGo: 3 = 30 detik, 2 = 1 menit, 1 = 3 menit
if (!in_array($strategy, ['reversal', 'trend', 'follow', 'adaptive', 'random'], true)) $strategy = 'adaptive';
if (!in_array($mode, ['auto_bet', 'predict_only'], true)) $mode = 'predict_only';
if (!in_array($type, [1, 2, 3], true)) $type = 3;

// List pola WL untuk Auto Follow WL + Auto Reverse (baru v2.5.0).
// Disimpan di config.json supaya tidak hilang saat bot ditutup;
// dikelola dari menu 8 (Kelola List Pola WL).
$listFollowWl = (isset($cfg['list_follow_wl']) && is_array($cfg['list_follow_wl'])) ? $cfg['list_follow_wl'] : [];
$listReverseWl = (isset($cfg['list_reverse_wl']) && is_array($cfg['list_reverse_wl'])) ? $cfg['list_reverse_wl'] : [];
// List pola bawaan (baru v2.5.5): diisi sekali kalau config.json
// belum punya list-nya sama sekali, lalu disimpan. Kalau user
// menghapus semua pola di menu 8, list kosong TIDAK diisi ulang.
if (!isset($cfg['list_follow_wl']) || !isset($cfg['list_reverse_wl'])) {
    if (!isset($cfg['list_follow_wl'])) $listFollowWl = listBawaanFollowWl();
    if (!isset($cfg['list_reverse_wl'])) $listReverseWl = listBawaanReverseWl();
    simpanListWl();
}
// Status fitur pola WL + Auto Parlay untuk jalan bot kali ini.
$followWlAktif = false;
$reverseWlAktif = false;
$autoParlayBatas = 0; // 0 = Auto Parlay mati; selain itu batas menang beruntun
$riwayatWl = '';      // urutan W/L sesi ini, misal "WLWWL" (statusWL)
$parlayMenang = 0;    // menang beruntun dalam siklus Auto Parlay berjalan
$hiloWarnaCadangan = 'red'; // warna pilihan strategi HiLo (lawan J,Q,K,A saat dibalik)

// Minimal taruhan server DIDIHUB (ketiga game): 1000.
$minBet = 1000;

$ua = (string)($cfg['user_agent'] ?? 'Mozilla/5.0 (Windows NT 10.0; Win64; x64; rv:164.0) Gecko/20100101 Firefox/164.0');
// Host API per game: WinGo di ddh32.com, X50/Dice di didihub.com.
// $apiBase/$origin diisi setelah game dipilih di menu bawah.
$apiBase = '';
$origin = '';
$apiWingo = 'https://ddh32.com/api/main';
$originWingo = 'https://ddh32.com';
$apiMulti = 'https://didihub.com/api/main';
$originMulti = 'https://didihub.com';

// --- Login pakai email + sandi (tanpa cari cookie) ---
// Endpoint dari kode situs: POST /api/main/user/email/login,
// body {email, password}, balasan berisi token (user_token).
// Email + sandi JUGA disimpan di config.json (plaintext) supaya
// bot bisa login ulang sendiri saat token kedaluwarsa, tanpa
// perlu ditanya. Itu risikonya: siapa pun yang memegang
// config.json bisa login ke akunmu. JANGAN bagikan config.json
// ke siapa pun.
function bacaSandi(string $pesan): string
{
    echo $pesan;
    $sembunyi = false;
    if (function_exists('shell_exec')) {
        $out = @shell_exec('stty -echo 2>/dev/null && echo OK');
        if (trim((string)$out) === 'OK') $sembunyi = true;
    }
    $sandi = fgets(STDIN);
    if ($sembunyi) {
        @shell_exec('stty echo 2>/dev/null');
        echo "\n";
    }
    if ($sandi === false) return '';
    return trim($sandi);
}

function loginEmail(string $email, string $password): ?string
{
    global $apiBase, $origin, $ua;
    $url = $apiBase . '/user/email/login';
    $body = json_encode(['email' => $email, 'password' => $password]);
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        'Content-Type: application/json',
        'Accept: application/json, text/plain, */*',
        'Origin: ' . $origin,
        'Referer: ' . $origin . '/',
        'User-Agent: ' . $ua,
    ]);
    $raw = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($raw === false || $raw === '') {
        echo "Login gagal: tidak ada balasan dari server (HTTP $http).\n";
        return null;
    }
    $resp = json_decode((string)$raw, true);
    if (!is_array($resp)) {
        echo "Login gagal: balasan server tidak dikenal (HTTP $http).\n";
        return null;
    }
    $token = $resp['token'] ?? $resp['data']['token'] ?? null;
    if (is_string($token) && $token !== '') return $token;
    $pesan = $resp['errMsg'] ?? $resp['msg'] ?? $resp['message'] ?? "HTTP $http";
    echo "Login gagal: $pesan\n";
    return null;
}

// Simpan token baru ke config.json (dan ke memori bot).
function simpanToken(string $token): void
{
    global $userToken, $cfg, $cfgPath;
    $userToken = $token;
    $cfg['user_token'] = $token;
    file_put_contents($cfgPath, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}

// Login otomatis pakai akun tersimpan di config.json (tanpa tanya).
// Dipakai supaya bot tetap jalan sendiri saat token kedaluwarsa.
// Kalau akun tersimpan gagal login, tidak dicoba lagi selama bot
// ini berjalan — bot akan bertanya ke pengguna sebagai gantinya.
function cobaLoginOtomatis(): bool
{
    global $cfg;
    static $gagal = false;
    if ($gagal) return false;
    $email = (string)($cfg['email'] ?? '');
    $sandi = (string)($cfg['password'] ?? '');
    if ($email === '' || $sandi === '') return false;
    echo "Login otomatis pakai akun tersimpan...\n";
    $token = loginEmail($email, $sandi);
    if ($token === null || $token === '') {
        $gagal = true;
        echo "Login otomatis gagal (akun tersimpan salah/kedaluwarsa?).\n";
        return false;
    }
    simpanToken($token);
    echo "Login otomatis berhasil. Token baru tersimpan.\n";
    return true;
}

// Minta email + sandi, login, simpan token baru ke config.json.
// Email + sandi disimpan di config.json supaya lain kali bot bisa
// login otomatis. Mengulang sampai login berhasil (pengguna bisa
// berhenti kapan saja dengan Ctrl+C) — jadi salah ketik email /
// sandi tidak membuat bot mati dan harus dijalankan ulang.
function mintaLogin(): bool
{
    global $cfg, $cfgPath;
    // 1. Coba dulu akun yang tersimpan di config.json (otomatis).
    if (cobaLoginOtomatis()) return true;
    $pesan = '';
    while (true) {
        tampilBanner();
        if ($pesan !== '') echo $pesan . "\n";
        // 2. Pilih: login atau daftar baru.
        echo "\033[1;36mAKUN DIDIHUB:\033[0m\n";
        echo "  1. login DIDIHUB\n";
        echo "  2. daftar DIDIHUB\n";
        $pilihAkun = tanya("Pilih [1/2, Enter = 1]: ", '1');
        if ($pilihAkun === '2') {
            echo "Membuka pendaftaran DIDIHUB di browser...\n";
            if (bukaBrowser(URL_DAFTAR_DIDIHUB)) {
                echo "Browser dibuka. Setelah selesai mendaftar, kembali ke sini dan login dengan akun barumu.\n";
            } else {
                echo "Tidak bisa membuka browser otomatis. Buka manual link ini:\n" . URL_DAFTAR_DIDIHUB . "\n";
                echo "Setelah selesai mendaftar, kembali ke sini dan login dengan akun barumu.\n";
            }
            // Lanjut ke login (pilihan 1) tanpa keluar dari bot.
        }
        // 3. Login pakai email + sandi.
        $email = tanya("Email (atau nomor HP): ", '');
        if ($email === '') { $pesan = "Email kosong. Coba lagi."; continue; }
        $sandi = bacaSandi("Sandi (tidak terlihat saat diketik): ");
        if ($sandi === '') { $pesan = "Sandi kosong. Coba lagi."; continue; }
        $token = loginEmail($email, $sandi);
        if ($token === null || $token === '') {
            $pesan = "Akun tidak terdeteksi (email/sandi salah atau server tidak merespons). Coba lagi.";
            continue;
        }
        simpanToken($token);
        $cfg['email'] = $email;
        $cfg['password'] = $sandi;
        file_put_contents($cfgPath, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        echo "Login berhasil. Token baru tersimpan di config.json (berlaku ~24 jam).\n";
        echo "Email + sandi tersimpan di config.json untuk login otomatis berikutnya.\n";
        return true;
    }
}

function tanya(string $pesan, string $bawaan = ''): string
{
    echo $pesan;
    $jawab = fgets(STDIN);
    if ($jawab === false) return $bawaan;
    $jawab = trim($jawab);
    return $jawab === '' ? $bawaan : $jawab;
}

// Logo GAWIR (ASCII art) di atas layar + area gulir: banner dicetak
// sekali di atas, lalu area gulir dibatasi ke baris di bawah banner
// supaya logo tetap di atas selama bot berjalan. Terminal yang
// tidak mendukung scroll region akan mengabaikan perintah itu
// (banner tetap tercetak normal di atas, tidak merusak apa pun).
// Dipanggil ulang setiap selesai memilih menu supaya layar bersih
// dan pilihan yang sudah dipilih tidak menumpuk.
// Cetak 9 baris logo GAWIR + info (dipakai tampilBanner()).
// Tiap baris diakhiri \033[K supaya sisa
// karakter dari baris lama terhapus saat logo menimpa layar.
function cetakLogo(): void
{
    global $VERSI_BOT, $infoLisensi;
    $garis = str_repeat('═', 42);
    echo "\033[1;36m";
    echo " ██████╗  █████╗ ██╗    ██╗██╗██████╗ \033[K\n";
    echo "██╔════╝ ██╔══██╗██║    ██║██╔══██╗\033[K\n";
    echo "██║  ███╗███████║██║ █╗ ██║██║██████╔╝\033[K\n";
    echo "██║   ██║██╔══██║██║███╗██║██║██╔══██╗\033[K\n";
    echo "╚██████╔╝██║  ██║╚███╔███╔╝██║██║  ██║\033[K\n";
    echo " ╚═════╝ ╚═╝  ╚═╝ ╚══╝╚══╝ ╚═╝╚═╝  ╚═╝\033[K\n";
    echo "\033[0m";
    echo "\033[0;90m" . $garis . "\033[0m\033[K\n";
    $info = "DIDIHUB BOT  •  v" . $VERSI_BOT;
    if ($infoLisensi !== '') $info .= "  •  " . $infoLisensi;
    echo "\033[1;33m" . $info . "\033[0m\033[K\n";
    echo "\033[0;90m" . $garis . "\033[0m\033[K\n";
}

function tampilBanner(): void
{
    echo "\033[r\033[2J\033[H";
    cetakLogo();
    // Banner 9 baris -> area gulir mulai baris 10.
    echo "\033[10;0r\033[10;1H";
}

// Kalau bot berhenti normal, kembalikan area gulir ke normal.
// (Kalau berhenti pakai Ctrl+C, area gulir dipulihkan saat bot
// dijalankan lagi — tampilBanner() selalu reset dulu. Kalau layar
// terasa aneh setelah Ctrl+C, ketik: reset)
register_shutdown_function(function () { echo "\033[r"; });

// Ukuran terminal (baris, kolom) lewat `stty size`; [0, 0] kalau
// gagal (misalnya stdin bukan terminal).
function ukuranLayar(): array
{
    $out = @shell_exec('stty size 2>/dev/null');
    if ($out === null || trim($out) === '') return [0, 0];
    $b = preg_split('/\s+/', trim($out));
    if (count($b) < 2) return [0, 0];
    return [(int)$b[0], (int)$b[1]];
}

// Dua baris ringkasan sesi di bawah logo (dipakai saat mulai dan
// saat gambar ulang header). Saldo diambil dari nilai terakhir
// (berubah selama bot jalan); modal awal tetap.
function cetakRingkasanSesi(): void
{
    global $nick, $saldo, $saldoGold, $modalAwal, $namaGame, $game, $pasar5d, $pasarWingo, $mode, $strategy, $nominal, $satuan, $martingale, $martingaleMult, $martingaleMax, $targetProfit, $batasSaldoBawah, $autoParlayBatas, $followWlAktif, $reverseWlAktif;
    if ($mode === 'predict_only') {
        echo "Prediksi saja (tanpa login)\n";
    } else {
        echo "Login sebagai: $nick | Diamond: $saldo | Gold: $saldoGold | Modal awal: " . number_format($modalAwal, 2, '.', '') . "\n";
    }
    $teksPasar = ($game === '5d') ? ' | Pasar: ' . (($pasar5d ?? 'sum') === 'posisi' ? 'Posisi A-E' : 'SUM') : (($game === 'wingo') ? ' | Pasar: ' . (['ukuran' => 'BIG/SMALL', 'empat' => 'BIG/SMALL/RED/GREEN', 'combo' => 'Combo ukuran+warna', 'angka' => 'Angka 0-9'][$pasarWingo ?? 'empat'] ?? 'BIG/SMALL/RED/GREEN') : '');
    echo "Game: $namaGame$teksPasar | Mode: $mode | Strategi: $strategy | Nominal: $nominal $satuan";
    if ($mode === 'auto_bet' && $martingale) echo " | Martingale: AKTIF (x" . sprintf('%g', $martingaleMult) . ", maks {$martingaleMax} level)";
    if ($mode === 'auto_bet' && $autoParlayBatas > 0) echo " | Auto Parlay: batas $autoParlayBatas menang";
    if ($followWlAktif || $reverseWlAktif) echo " | Pola WL: " . trim(($followWlAktif ? 'Follow ' : '') . ($reverseWlAktif ? 'Reverse' : ''));
    if ($mode === 'auto_bet' && $targetProfit > 0) echo " | Target profit: $targetProfit $satuan";
    if ($mode === 'auto_bet' && $batasSaldoBawah > 0) echo " | Berhenti jika saldo < $batasSaldoBawah $satuan";
    echo "\nBerhenti: Ctrl+C\n\n";
}

// Dipanggil di awal tiap periode. Kalau ukuran terminal berubah
// sejak bot mulai (keyboard buka/tutup, rotasi HP, ganti font),
// Termux mereset area gulir dan logo ikut kegeser ke atas.
// Kalau begitu, gambar ulang logo + ringkasan sesi dan kunci lagi
// area gulirnya. Riwayat periode di layar ikut terhapus (tetap ada
// di scrollback). Tidak melakukan apa-apa kalau ukuran sama atau
// tidak bisa dibaca — jadi tidak ada kedipan tiap periode.
function gambarUlangHeader(): void
{
    global $ukuranLayarAwal;
    [$baris, $kolom] = ukuranLayar();
    if ($baris <= 0 || $kolom <= 0) return;
    $awal = $ukuranLayarAwal ?? [0, 0];
    if ($awal === [0, 0]) {
        // Ukuran awal belum diketahui (stty gagal saat mulai):
        // jadikan ukuran sekarang sebagai patokan, tanpa menggambar ulang.
        $ukuranLayarAwal = [$baris, $kolom];
        return;
    }
    if ($awal === [$baris, $kolom]) return;
    $ukuranLayarAwal = [$baris, $kolom];
    tampilBanner();
    cetakRingkasanSesi();
}

// Buka URL di browser HP (untuk pendaftaran DIDIHUB). Coba
// Termux:API dulu, lalu Android Activity Manager (Chrome dulu,
// kalau gagal pakai browser bawaan). Mengembalikan true kalau
// perintah pembuka berhasil dijalankan.
function bukaBrowser(string $url): bool
{
    $u = escapeshellarg($url);
    // 1) Termux:API (perlu aplikasi Termux:API + paket termux-api).
    $ada = trim((string)shell_exec('command -v termux-open-url 2>/dev/null'));
    if ($ada !== '') {
        exec("termux-open-url $u >/dev/null 2>&1 &");
        return true;
    }
    // 2) Android Activity Manager.
    $am = trim((string)shell_exec('command -v am 2>/dev/null'));
    if ($am === '' && is_executable('/system/bin/am')) $am = '/system/bin/am';
    if ($am !== '') {
        $keluar = [];
        exec("$am start -n com.android.chrome/com.google.android.apps.chrome.Main -a android.intent.action.VIEW -d $u 2>&1", $keluar);
        $teks = implode("\n", $keluar);
        if (stripos($teks, 'Error') === false && stripos($teks, 'not found') === false) return true;
        exec("$am start -a android.intent.action.VIEW -d $u >/dev/null 2>&1");
        return true;
    }
    return false;
}

// Ambil URL biasa (tanpa token DIDIHUB) — untuk lisensi & update.
// Mengembalikan ['body' => ..., 'waktuServer' => timestamp|0]
// (waktuServer dari header Date, dipakai sebagai jam tepercaya
// supaya masa aktif lisensi tidak bisa diakali dengan mengubah
// jam HP) atau null kalau gagal.
function ambilUrl(string $url): ?array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 10);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    $out = curl_exec($ch);
    if ($out === false) return null;
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $ukuranHeader = (int)curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $header = substr((string)$out, 0, $ukuranHeader);
    $body = substr((string)$out, $ukuranHeader);
    if ($http < 200 || $http >= 300) return null;
    $waktuServer = 0;
    if (preg_match('/^Date:\s*(.+)$/mi', $header, $m)) {
        $waktuServer = (int)strtotime(trim($m[1]));
    }
    return ['body' => $body, 'waktuServer' => $waktuServer];
}

// Panggil API server lisensi/pembayaran (JSON). GET pakai query,
// POST pakai body JSON. Mengembalikan array hasil atau null kalau
// server tidak terjangkau / jawabannya bukan JSON / HTTP bukan 2xx.
function serverApi(string $aksi, array $data = [], string $method = 'POST'): ?array
{
    $server = rtrim(URL_SERVER_LISENSI, '/');
    if ($server === '') return null;
    $url = $server . '/api.php?aksi=' . urlencode($aksi);
    $ch = curl_init($url);
    if (strtoupper($method) === 'GET') {
        $url .= (strpos($url, '?') !== false ? '&' : '?') . http_build_query($data);
        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_HTTPGET, true);
    } else {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    }
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 20);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_USERAGENT, 'DIDIHUB-BOT');
    $body = curl_exec($ch);
    $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false || $http < 200 || $http >= 300) return null;
    $j = json_decode((string)$body, true);
    return is_array($j) ? $j : null;
}

// Beli lisensi lewat server (Tripay QRIS). Mengembalikan kunci
// lisensi (plaintext) kalau pembayaran lunas, atau '' kalau
// batal/kedaluwarsa/gagal. Kunci langsung disimpan ke config.json
// supaya tidak perlu diketik manual.
function beliLisensi(string $paketId): string
{
    global $cfg, $cfgPath;
    $paket = PAKET_LISENSI[$paketId] ?? null;
    if ($paket === null) return '';
    // 1) Buat pesanan di server.
    $buat = serverApi('buat-pesanan', ['paket' => $paketId]);
    if (!is_array($buat) || ($buat['ok'] ?? false) !== true) {
        echo "Gagal membuat pesanan: " . ($buat['pesan'] ?? 'server tidak terjangkau') . "\n";
        return '';
    }
    $orderId = (string)($buat['order_id'] ?? '');
    $jumlah = (int)($buat['amount'] ?? $paket['harga']);
    $checkout = (string)($buat['checkout_url'] ?? '');
    $kedaluwarsa = (int)($buat['expired_at'] ?? 0);
    echo "Pesanan $orderId — bayar Rp" . number_format($jumlah, 0, '.', '.') . " ({$paket['label']}) lewat QRIS.\n";
    if ($checkout !== '') {
        if (bukaBrowser($checkout)) {
            echo "Halaman pembayaran dibuka — scan QR dan bayar di sana.\n";
        } else {
            echo "Buka link pembayaran ini: $checkout\n";
        }
    } elseif (($buat['qr_url'] ?? '') !== '') {
        echo "Kode QR: " . $buat['qr_url'] . "\n";
    }
    // 2) Tunggu pembayaran (tanya status ke server tiap 10 detik).
    $batas = $kedaluwarsa > 0 ? $kedaluwarsa : (time() + 600);
    while (time() < $batas) {
        sleep(10);
        $st = serverApi('status-pesanan', ['order_id' => $orderId], 'GET');
        if (!is_array($st)) {
            echo "\r(Server tidak terjangkau — menunggu...)";
            continue;
        }
        $status = (string)($st['status'] ?? '');
        if ($status === 'lunas' && ($st['kunci'] ?? '') !== '') {
            $kunciBaru = (string)$st['kunci'];
            $cfg['lisensi_key'] = $kunciBaru;
            file_put_contents($cfgPath, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
            echo "\nPembayaran diterima! Kunci lisensimu: $kunciBaru\n";
            return $kunciBaru;
        }
        if ($status === 'kedaluwarsa' || $status === 'gagal') {
            echo "\nPesanan kedaluwarsa/batal. Silakan buat pesanan baru.\n";
            return '';
        }
        $sisa = max(0, $batas - time());
        echo "\rMenunggu pembayaran... (sisa " . gmdate('i:s', $sisa) . ", Ctrl+C untuk batal)";
    }
    echo "\nWaktu pembayaran habis. Silakan buat pesanan baru.\n";
    return '';
}

// Cek lisensi bot ke server utama. Kunci dimasukkan sekali, lalu
// disimpan di config.json (lisensi_key). Masa aktif dicek dengan
// jam server (header Date). Kalau server tidak terjangkau, pakai
// cache lisensi (maks 24 jam); kalau tidak ada cache, bot berhenti.
// Daftar kunci di server hanya berisi HASH (bcrypt), bukan kunci
// aslinya — jadi aman walau file lisensinya bisa dilihat orang.
function cekLisensi(): void
{
    global $cfg, $cfgPath;
    // Daftar lisensi diambil dari server kamu kalau sudah dipasang,
    // kalau belum dari GitHub seperti biasa.
    $urlLisensi = URL_SERVER_LISENSI !== ''
        ? rtrim(URL_SERVER_LISENSI, '/') . '/api.php?aksi=lisensi'
        : URL_LISENSI;
    if ($urlLisensi === '') {
        echo "(Server lisensi belum diatur — pengecekan lisensi dilewati.)\n";
        return;
    }
    $kunci = trim((string)($cfg['lisensi_key'] ?? ''));
    // Belum ada kunci tersimpan: tawarkan menu — masukkan kunci
    // sendiri, hubungi admin lewat Telegram, atau beli lisensi
    // (kalau server sudah dipasang). Menu berulang sampai kunci
    // dimasukkan (atau Ctrl+C).
    while ($kunci === '') {
        echo "\n\033[1;36mLISENSI BOT:\033[0m\n";
        echo "  1. Masukkan lisensi\n";
        echo "  2. Hubungi admin (Telegram)\n";
        if (URL_SERVER_LISENSI !== '') {
            echo "\n  \033[1;33mBELI LISENSI\033[0m\n";
            foreach (PAKET_LISENSI as $id => $p) {
                echo "  $id. {$p['label']}\n";
            }
        }
        $pilihan = URL_SERVER_LISENSI !== '' ? '[1/2/3/4/5' : '[1/2';
        $pilihLisensi = tanya("Pilih $pilihan, Enter = 1]: ", '1');
        if ($pilihLisensi === '2') {
            if (bukaBrowser(URL_ADMIN_TELEGRAM)) {
                echo "Membuka Telegram admin... Minta kunci lisensinya, lalu kembali ke sini.\n";
            } else {
                echo "Tidak bisa membuka Telegram otomatis. Buka manual: " . URL_ADMIN_TELEGRAM . "\n";
            }
            continue; // kembali ke menu — setelah dapat kunci, pilih 1
        }
        if (URL_SERVER_LISENSI !== '' && isset(PAKET_LISENSI[$pilihLisensi])) {
            $kunciBaru = beliLisensi($pilihLisensi);
            if ($kunciBaru !== '') $kunci = $kunciBaru;
            continue; // lunas -> keluar loop; gagal -> kembali ke menu
        }
        $kunci = trim(tanya("Masukkan kunci lisensi bot: "));
        if ($kunci === '') {
            echo "Kunci lisensi wajib diisi. Pilih 1 untuk memasukkan kunci, 2 untuk hubungi admin" . (URL_SERVER_LISENSI !== '' ? ", atau 3/4/5 untuk beli lisensi" : "") . ".\n";
        }
    }
    $cachePath = __DIR__ . '/lisensi-cache.json';
    $data = null;
    $waktuServer = 0;
    $ambil = ambilUrl($urlLisensi);
    if ($ambil !== null) {
        $data = json_decode($ambil['body'], true);
        $waktuServer = (int)($ambil['waktuServer'] ?? 0);
        if (is_array($data)) {
            file_put_contents($cachePath, json_encode(['diambil' => time(), 'data' => $data], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
        }
    }
    if (!is_array($data)) {
        // Server tidak terjangkau: pakai cache kalau masih segar (< 24 jam).
        if (file_exists($cachePath)) {
            $cache = json_decode((string)file_get_contents($cachePath), true);
            if (is_array($cache) && isset($cache['data']) && (time() - (int)($cache['diambil'] ?? 0)) < 86400) {
                $data = $cache['data'];
                echo "(Server lisensi tidak terjangkau — memakai cache lisensi.)\n";
            }
        }
    }
    if (!is_array($data) || !isset($data['keys']) || !is_array($data['keys'])) {
        echo "Tidak bisa memeriksa lisensi (server lisensi tidak terjangkau dan tidak ada cache). Coba lagi nanti.\n";
        exit(1);
    }
    $cocok = null;
    foreach ($data['keys'] as $hash => $info) {
        if (is_string($hash) && password_verify($kunci, $hash)) { $cocok = $info; break; }
    }
    if (!is_array($cocok)) {
        echo "Kunci lisensi tidak dikenal. Minta kunci yang benar ke admin bot (Telegram: " . URL_ADMIN_TELEGRAM . ").\n";
        exit(1);
    }
    $sekarang = $waktuServer > 0 ? $waktuServer : time();
    $exp = $cocok['exp'] ?? null;
    if (is_string($exp) && $exp !== '' && $sekarang > strtotime($exp . ' 23:59:59')) {
        echo "Masa aktif lisensi habis pada $exp. Hubungi admin bot untuk perpanjangan (Telegram: " . URL_ADMIN_TELEGRAM . ").\n";
        exit(1);
    }
    // Simpan kunci supaya lain kali tidak ditanya lagi.
    if (($cfg['lisensi_key'] ?? '') !== $kunci) {
        $cfg['lisensi_key'] = $kunci;
        file_put_contents($cfgPath, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
    }
    $nama = (string)($cocok['nama'] ?? '');
    $masa = (is_string($exp) && $exp !== '') ? "sampai $exp" : 'PERMANEN';
    echo "Lisensi aktif" . ($nama !== '' ? " ($nama)" : '') . " — berlaku $masa.\n";
    // Status singkat untuk baris info di bawah logo GAWIR.
    $GLOBALS['infoLisensi'] = 'Lisensi: ' . ($nama !== '' ? $nama : '?') . ' • ' . ((is_string($exp) && $exp !== '') ? "s/d $exp" : 'PERMANEN');
}

// Cek update ke server utama. Kalau ada versi baru, unduh file bot
// terbaru dan ganti file ini (config.json tidak disentuh; salinan
// lama disimpan sebagai didihub-jwt.php.bak). Dipanggil dengan
// perintah: php didihub-jwt.php update
function cekUpdate(bool $paksa = false): void
{
    global $VERSI_BOT;
    if (URL_VERSI === '' || URL_UPDATE === '') {
        if ($paksa) echo "URL update belum diatur di script (URL_VERSI / URL_UPDATE).\n";
        return;
    }
    $ambil = ambilUrl(URL_VERSI);
    if ($ambil === null) {
        echo "Tidak bisa memeriksa update (server tidak terjangkau).\n";
        return;
    }
    $info = json_decode($ambil['body'], true);
    $baru = (string)($info['versi'] ?? '');
    if ($baru === '' || !version_compare($baru, $VERSI_BOT, '>')) {
        echo "Bot sudah versi terbaru (v$VERSI_BOT).\n";
        return;
    }
    echo "Ada update bot: v$VERSI_BOT -> v$baru.\n";
    if (!$paksa) {
        $jawab = strtolower(trim(tanya("Update sekarang? [Y/n]: ", 'Y')));
        if ($jawab !== '' && $jawab !== 'y' && $jawab !== 'ya') {
            echo "Lanjut dengan versi lama.\n";
            return;
        }
    }
    $unduh = ambilUrl(URL_UPDATE);
    if ($unduh === null || strpos($unduh['body'], 'DIDIHUB - BOT GABUNGAN') === false) {
        echo "Gagal mengunduh update (server tidak terjangkau / file tidak valid).\n";
        return;
    }
    if (!preg_match("/\\\$VERSI_BOT\s*=\s*'([^']+)'/", $unduh['body'], $m) || !version_compare($m[1], $VERSI_BOT, '>')) {
        echo "File update tidak valid (versi tidak lebih baru).\n";
        return;
    }
    $file = __FILE__;
    copy($file, $file . '.bak');
    file_put_contents($file, $unduh['body']);
    echo "Bot diperbarui ke v$baru. Jalankan lagi: php didihub-jwt.php\n";
    exit(0);
}

// Perintah khusus: php didihub-jwt.php update -> perbarui bot dari
// server utama (butuh lisensi aktif dulu), lalu berhenti.
if (isset($argv[1]) && $argv[1] === 'update') {
    cekLisensi();
    cekUpdate(true);
    exit(0);
}
// Jalan normal: lisensi dicek dulu sebelum menu game.
cekLisensi();

// --- Menu awal: pilih game, mode + strategi, tanpa edit config.json ---
// Kalkulator modal Martingale: hitung total modal yang diperlukan
// untuk bertahan sampai batas lose maksimal.
//   taruhan awal (nominal), pengali, batas lose (level)
// Modal = nominal x (1 + pengali + pengali^2 + ... + pengali^(level-1))
//       = nominal x (pengali^level - 1) / (pengali - 1)  [pengali > 1]
//       = nominal x level                                [pengali = 1]
// Contoh: nominal 1000, pengali 2, batas lose 8 -> 255000.
// Dipanggil dari PILIH GAME (7), lalu kembali ke menu game.
function kalkulatorModal(): void
{
    global $nominal;
    echo "\033[1;36mKALKULATOR MODAL (Martingale)\033[0m\n";
    echo "Hitung total modal yang diperlukan untuk bertahan sampai\n";
    echo "batas lose maksimal.\n\n";
    $jawabNominal = tanya("Taruhan awal [Enter = $nominal]: ", (string)$nominal);
    $nom = (int)$jawabNominal;
    if ($nom <= 0) $nom = (int)$nominal;
    $jawabMult = tanya("Pengali Martingale, misal 1 (tetap) / 1.5 / 2 / 2.5 [Enter = 2]: ", '2');
    $mult = (float)str_replace(',', '.', $jawabMult);
    if ($mult < 1) $mult = 2.0;
    if ($mult > 5) { $mult = 5.0; echo "Pengali dibatasi maksimal 5 demi keamanan.\n"; }
    $jawabMax = tanya("Batas lose maksimal (level) [Enter = 7]: ", '7');
    $maks = (int)$jawabMax;
    if ($maks < 1) $maks = 7;
    // Tanpa cap: batas lose boleh berapa pun (sesuai permintaan).

    echo "\n";
    echo "Taruhan awal : $nom\n";
    echo "Pengali      : " . sprintf('%g', $mult) . "\n";
    echo "Batas lose   : $maks level\n";
    echo "\n";
    echo "Progresi taruhan:\n";
    $total = 0.0;
    for ($i = 0; $i < $maks; $i++) {
        $t = round($nom * pow($mult, $i));
        $total += $t;
        $level = $i + 1;
        echo "  Level $level (kalah {$i}x): " . number_format($t, 0, '.', '') . "  (total: " . number_format($total, 0, '.', '') . ")\n";
    }
    echo "\n";
    echo "\033[1;33mModal yang diperlukan: " . number_format($total, 0, '.', '') . "\033[0m\n";
    echo "Artinya: siapkan " . number_format($total, 0, '.', '') . " supaya bisa bertahan $maks kalah\n";
    echo "beruntun (setelah itu taruhan balik ke nominal awal).\n";
    echo "\n";
    tanya("Tekan Enter untuk kembali... ", '');
}

// ---------- AUTO PARLAY + POLA WL (baru v2.5.0, dari LC BOT) ----------
// Auto Parlay: taruhan naik x pengali setiap MENANG dari bet awal,
// sampai batas menang beruntun, lalu balik ke nominal. Kalah ->
// parlay putus dan Martingale kompensasi kekalahan berjalan normal
// seperti biasa. Menang saat kompensasi Martingale -> balik nominal,
// parlay mulai lagi dari awal.
// Contoh nominal 1000, pengali 2, batas 3:
//   1000 W -> 2000 W -> 4000 W -> balik 1000
//   1000 W -> 2000 L -> 2000 (kompensasi) W -> balik 1000
function taruhanBerikut(int $loseStreak): int
{
    global $nominal, $martingale, $martingaleMax, $martingaleMult, $autoParlayBatas, $parlayMenang;
    if (!$martingale) return $nominal;
    if ($loseStreak > 0) {
        // Kompensasi kekalahan (Martingale biasa).
        return (int)round($nominal * pow($martingaleMult, $loseStreak % $martingaleMax));
    }
    if ($autoParlayBatas > 0 && $parlayMenang > 0) {
        // Naik karena menang beruntun (Auto Parlay).
        return (int)round($nominal * pow($martingaleMult, $parlayMenang));
    }
    return $nominal;
}

// Catat hasil ronde ke riwayat W/L (statusWL) + perbarui siklus
// Auto Parlay. $loseStreakSebelum = kalah beruntun SEBELUM ronde
// ini dinilai (untuk tahu menang ini menang pemulihan atau bukan).
function catatWl(bool $menang, int $loseStreakSebelum): void
{
    global $riwayatWl, $parlayMenang, $autoParlayBatas, $mode;
    $riwayatWl .= $menang ? 'W' : 'L';
    if (strlen($riwayatWl) > 200) $riwayatWl = substr($riwayatWl, -200);
    if ($mode !== 'auto_bet' || $autoParlayBatas <= 0) return;
    if (!$menang) { $parlayMenang = 0; return; } // kalah: parlay putus
    if ($loseStreakSebelum > 0) { $parlayMenang = 0; return; } // menang pemulihan: parlay mulai lagi
    $parlayMenang++;
    if ($parlayMenang >= $autoParlayBatas) $parlayMenang = 0; // batas menang tercapai: balik nominal
}

// Cari pola WL yang cocok dengan akhir riwayat W/L sesi ini.
// Kalau beberapa pola cocok, yang TERPANJANG yang dipakai; seri
// -> Reverse didahulukan. Mengembalikan null kalau tidak ada cocok.
function polaWlTerbaik(): ?array
{
    global $riwayatWl, $listFollowWl, $listReverseWl, $followWlAktif, $reverseWlAktif;
    $terbaik = null;
    $cekList = function (array $list, string $fitur) use (&$terbaik, $riwayatWl) {
        foreach ($list as $item) {
            if (!is_array($item)) continue;
            $pola = strtoupper((string)($item['pola'] ?? ''));
            if ($pola === '' || strlen($pola) > strlen($riwayatWl)) continue;
            if (substr($riwayatWl, -strlen($pola)) !== $pola) continue;
            if ($terbaik === null || strlen($pola) > strlen($terbaik['pola'])) {
                $terbaik = [
                    'fitur' => $fitur,
                    'judul' => (string)($item['judul'] ?? ''),
                    'pola' => $pola,
                    'mode' => strtolower((string)($item['mode'] ?? 'lawan')),
                ];
            }
        }
    };
    if ($reverseWlAktif) $cekList($listReverseWl, 'reverse');
    if ($followWlAktif) $cekList($listFollowWl, 'follow');
    return $terbaik;
}

// Lawan dari pilihan taruhan (untuk membalik bet/prediksi).
// X50 (4 warna) dan Dice (6 muka) tidak punya lawan alami —
// pilihan dikembalikan apa adanya.
function balikPilihan(string $game, string $pilih): string
{
    global $hiloWarnaCadangan;
    if ($game === 'wingo') {
        if (ctype_digit($pilih)) return (string)(9 - (int)$pilih); // angka -> cerminnya
        return ['big' => 'small', 'small' => 'big', 'red' => 'green', 'green' => 'red', 'sr' => 'bg', 'bg' => 'sr', 'sg' => 'br', 'br' => 'sg'][$pilih] ?? $pilih;
    }
    if ($game === 'dt') {
        if ($pilih === '0') return '1'; // DRAGON -> TIGER
        if ($pilih === '1') return '0'; // TIGER -> DRAGON
        return $pilih; // TIE tetap TIE
    }
    if ($game === '5d') return ['13' => '12', '12' => '13', '11' => '10', '10' => '11'][$pilih] ?? $pilih;
    if ($game === 'hilo') {
        if ($pilih === 'red') return 'black';
        if ($pilih === 'black') return 'red';
        if ($pilih === 'face') return $hiloWarnaCadangan; // J,Q,K,A -> warna pilihan strategi
    }
    return $pilih;
}

// Terapkan pola WL ke pilihan ronde ini.
// Mengembalikan [pilihan tampilan, pilihan bet, catatan]:
// - Follow WL mode LAWAN: bet dibalik, tampilan prediksi tetap asli.
// - Follow WL mode IKUTI: bet normal, tidak dibalik.
// - Reverse: prediksi (tampilan) dan bet dibalik sekaligus.
function terapkanPolaWl(string $game, string $pilih): array
{
    if ($game === 'x50' || $game === 'dice') return [$pilih, $pilih, ''];
    $cocok = polaWlTerbaik();
    if ($cocok === null) return [$pilih, $pilih, ''];
    if ($cocok['fitur'] === 'follow' && $cocok['mode'] === 'ikuti') {
        return [$pilih, $pilih, "Pola Follow WL '{$cocok['judul']}' ({$cocok['pola']}) cocok — mode IKUTI, bet normal."];
    }
    $balik = balikPilihan($game, $pilih);
    if ($cocok['fitur'] === 'reverse') {
        return [$balik, $balik, "Pola Reverse '{$cocok['judul']}' ({$cocok['pola']}) cocok — prediksi & bet dibalik."];
    }
    return [$pilih, $balik, "Pola Follow WL '{$cocok['judul']}' ({$cocok['pola']}) cocok — bet dibalik, prediksi tetap."];
}

function simpanListWl(): void
{
    global $cfg, $cfgPath, $listFollowWl, $listReverseWl;
    $cfg['list_follow_wl'] = $listFollowWl;
    $cfg['list_reverse_wl'] = $listReverseWl;
    file_put_contents($cfgPath, json_encode($cfg, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");
}

function tampilListWl(): void
{
    global $listFollowWl, $listReverseWl;
    echo "List Auto Follow WL:\n";
    if (count($listFollowWl) === 0) echo "  (kosong)\n";
    foreach ($listFollowWl as $i => $it) {
        echo "  " . ($i + 1) . ". {$it['judul']} — pola {$it['pola']} — mode " . strtoupper((string)($it['mode'] ?? 'lawan')) . "\n";
    }
    echo "List Auto Reverse:\n";
    if (count($listReverseWl) === 0) echo "  (kosong)\n";
    foreach ($listReverseWl as $i => $it) {
        echo "  " . ($i + 1) . ". {$it['judul']} — pola {$it['pola']} — selalu LAWAN\n";
    }
}

// Menu kelola list pola WL (PILIH GAME 8). List tersimpan di
// config.json. Contoh dari LC BOT: Follow judul ZZ pola WLW mode
// LAWAN; Reverse judul 212 pola WWLWW.
// List pola bawaan bot (dipakai seed awal + menu otomatis).
function listBawaanFollowWl(): array
{
    return [
        ['judul' => 'ZZ',     'pola' => 'WLW',  'mode' => 'lawan'],
        ['judul' => 'L3',     'pola' => 'LLL',  'mode' => 'lawan'],
        ['judul' => 'W3',     'pola' => 'WWW',  'mode' => 'lawan'],
        ['judul' => 'WLL',    'pola' => 'WLL',  'mode' => 'lawan'],
        ['judul' => 'LWW',    'pola' => 'LWW',  'mode' => 'lawan'],
        ['judul' => 'Zigzag', 'pola' => 'WLWL', 'mode' => 'lawan'],
        ['judul' => 'Zigzag2','pola' => 'LWLW', 'mode' => 'lawan'],
    ];
}

function listBawaanReverseWl(): array
{
    return [
        ['judul' => '212',     'pola' => 'WWLWW'],
        ['judul' => 'L4',      'pola' => 'LLLL'],
        ['judul' => 'W4',      'pola' => 'WWWW'],
        ['judul' => 'WWLL',    'pola' => 'WWLL'],
        ['judul' => 'LLWW',    'pola' => 'LLWW'],
        ['judul' => 'Zigzag5', 'pola' => 'WLWLW'],
        ['judul' => 'Zigzag5b','pola' => 'LWLWL'],
    ];
}

function kelolaListWl(): void
{
    global $listFollowWl, $listReverseWl;
    while (true) {
        // Dua pilihan (baru v2.5.6): list otomatis dari bot atau custom.
        tampilBanner();
        echo "\033[1;36mKELOLA LIST POLA WL:\033[0m\n";
        tampilListWl();
        echo "\n  0. Kembali\n";
        echo "  1. List otomatis dari bot (pakai list bawaan bot)\n";
        echo "  2. Custom (tambah/lihat/hapus list sendiri)\n";
        $pilihAwal = tanya("Pilih [0/1/2, Enter = 0]: ", '0');
        if ($pilihAwal === '0') return;
        if ($pilihAwal === '1') {
            $yakin = strtolower(trim(tanya("Timpa list sekarang dengan list bawaan bot? [y/N]: ", 'n')));
            if ($yakin !== 'y') { echo "Batal.\n"; tanya("Tekan Enter... ", ''); continue; }
            $listFollowWl = listBawaanFollowWl();
            $listReverseWl = listBawaanReverseWl();
            simpanListWl();
            echo "List otomatis dari bot terpasang dan tersimpan di config.json:\n";
            tampilListWl();
            tanya("Tekan Enter... ", '');
            continue;
        }
        if ($pilihAwal !== '2') continue;
        // Custom: tambah/hapus list sendiri.
        while (true) {
        tampilBanner();
        echo "\033[1;36mKELOLA LIST POLA WL (CUSTOM):\033[0m\n";
        tampilListWl();
        echo "\n  0. Kembali\n";
        echo "  1. Tambah list Follow WL\n";
        echo "  2. Tambah list Reverse\n";
        echo "  3. Hapus list Follow WL\n";
        echo "  4. Hapus list Reverse\n";
        $pilihMenu = tanya("Pilih [0/1/2/3/4, Enter = 0]: ", '0');
        if ($pilihMenu === '0') break;
        if ($pilihMenu === '1' || $pilihMenu === '2') {
            $judul = trim(tanya("Judul list (misal ZZ): ", ''));
            if ($judul === '') { echo "Judul kosong, batal.\n"; tanya("Tekan Enter... ", ''); continue; }
            $pola = strtoupper(trim(tanya("Pola W/L (misal WLW): ", '')));
            if (!preg_match('/^[WL]+$/', $pola)) { echo "Pola hanya boleh huruf W dan L, batal.\n"; tanya("Tekan Enter... ", ''); continue; }
            if ($pilihMenu === '1') {
                $modePola = tanya("Mode [1 = LAWAN, 2 = IKUTI, Enter = 1]: ", '1');
                $listFollowWl[] = ['judul' => $judul, 'pola' => $pola, 'mode' => ($modePola === '2' ? 'ikuti' : 'lawan')];
            } else {
                $listReverseWl[] = ['judul' => $judul, 'pola' => $pola];
            }
            simpanListWl();
            echo "List '$judul' ($pola) tersimpan di config.json.\n";
            tanya("Tekan Enter... ", '');
        } elseif ($pilihMenu === '3' || $pilihMenu === '4') {
            $daftar = $pilihMenu === '3' ? $listFollowWl : $listReverseWl;
            if (count($daftar) === 0) { echo "List kosong.\n"; tanya("Tekan Enter... ", ''); continue; }
            $nomor = (int)tanya("Nomor list yang dihapus [Enter = batal]: ", '0');
            if ($nomor < 1 || $nomor > count($daftar)) { echo "Batal.\n"; tanya("Tekan Enter... ", ''); continue; }
            $terhapus = $daftar[$nomor - 1];
            array_splice($daftar, $nomor - 1, 1);
            if ($pilihMenu === '3') $listFollowWl = $daftar; else $listReverseWl = $daftar;
            simpanListWl();
            echo "List '{$terhapus['judul']}' dihapus.\n";
            tanya("Tekan Enter... ", '');
        }
        }
    }
}

// Pilihan hanya berlaku untuk jalan bot kali ini; config.json tidak diubah.
// Tiap menu punya "0. Kembali" untuk balik ke menu sebelumnya
// (dari PILIH GAME, 0 = keluar bot).
$langkah = 'game';
$type5d = 131;
$pasar5d = 'sum'; // 5D: 'sum' (default) atau 'posisi' (A-E bergiliran)
$pasarWingo = 'empat'; // WinGo: 'ukuran' | 'empat' | 'combo'
while (true) {
    if ($langkah === 'game') {
        echo "\033[1;36mPILIH GAME:\033[0m\n";
        echo "  0. Kembali (keluar)\n";
        echo "  1. WinGo\n";
        echo "  2. X50\n";
        echo "  3. Dice\n";
        echo "  4. Dragon Tiger\n";
        echo "  5. 5D Lotre\n";
        echo "  6. HiLo\n";
        echo "  7. Kalkulator Modal\n";
        echo "  8. Kelola List Pola WL\n";
        $pilihGame = tanya("Pilih game [0/1/2/3/4/5/6/7/8]: ", '1');
        if ($pilihGame === '0') { echo "Bot berhenti.\n"; exit(0); }
        if ($pilihGame === '7') {
            kalkulatorModal();
            tampilBanner();
            continue;
        }
        if ($pilihGame === '8') {
            kelolaListWl();
            tampilBanner();
            continue;
        }
        $daftarGame = ['1' => 'wingo', '2' => 'x50', '3' => 'dice', '4' => 'dt', '5' => '5d', '6' => 'hilo'];
        $game = $daftarGame[$pilihGame] ?? 'wingo';
        if ($game === 'wingo') {
            $apiBase = $apiWingo;
            $origin = $originWingo;
        } else {
            $apiBase = $apiMulti;
            $origin = $originMulti;
        }
        $satuan = ($game === 'wingo' || $game === '5d') ? 'koin' : 'diamond';
        tampilBanner(); // bersihkan pilihan game yang sudah dipilih
        $langkah = $game === '5d' ? 'durasi' : ($game === 'wingo' ? 'pasarwingo' : 'mode');
    } elseif ($langkah === 'pasarwingo') {
        // Pasar WinGo (baru v2.5.2): 1. BIG/SMALL saja,
        // 2. BIG/SMALL/RED/GREEN pilih satu (sinyal terkuat),
        // 3. Combo ukuran+warna sekali bet (S/R, S/G, B/R, B/G).
        echo "\033[1;36mPILIH PASAR WINGO:\033[0m\n";
        echo "  0. Kembali (pilih game)\n";
        echo "  1. BIG/SMALL saja\n";
        echo "  2. BIG/SMALL/RED/GREEN (pilih satu, sinyal terkuat)\n";
        echo "  3. BIG/SMALL + WARNA (combo sekali bet: S/R, S/G, B/R, B/G)\n";
        echo "  4. ANGKA 0-9 saja (satu angka prediksi bot, odds 9x)\n";
        $pilihPasarWingo = tanya("Pilih pasar [0/1/2/3/4, Enter = 2]: ", '2');
        if ($pilihPasarWingo === '0') { tampilBanner(); $langkah = 'game'; continue; }
        $pasarWingo = ['1' => 'ukuran', '2' => 'empat', '3' => 'combo', '4' => 'angka'][$pilihPasarWingo] ?? 'empat';
        tampilBanner(); // bersihkan pilihan pasar yang sudah dipilih
        $langkah = 'mode';
    } elseif ($langkah === 'durasi') {
        // Durasi 5D: 131 = Super Cepat 30 detik, 132 = Cepat 1 menit,
        // 133 = Standar 3 menit. Default 131 (sama seperti situs).
        echo "\033[1;36mPILIH DURASI 5D:\033[0m\n";
        echo "  0. Kembali (pilih game)\n";
        echo "  1. Super Cepat (30 detik)\n";
        echo "  2. Cepat (1 menit)\n";
        echo "  3. Standar (3 menit)\n";
        $pilihType5d = tanya("Pilih durasi [0/1/2/3, Enter = 1]: ", '1');
        if ($pilihType5d === '0') { tampilBanner(); $langkah = 'game'; continue; }
        $type5d = ['1' => 131, '2' => 132, '3' => 133][$pilihType5d] ?? 131;
        tampilBanner(); // bersihkan pilihan durasi yang sudah dipilih
        $langkah = 'pasar';
    } elseif ($langkah === 'pasar') {
        // Pasar 5D: SUM (seperti dulu) atau Posisi A-E bergiliran
        // (High/Low selang-seling: A High, B Low, C High, D Low,
        // E High, lalu A Low, B High, dan seterusnya).
        echo "\033[1;36mPILIH PASAR 5D:\033[0m\n";
        echo "  0. Kembali (pilih durasi)\n";
        echo "  1. SUM (High/Low/Odd/Even dari jumlah 5 angka)\n";
        echo "  2. Posisi A-E bergiliran (tiap posisi High lalu Low)\n";
        $pilihPasar = tanya("Pilih pasar [0/1/2, Enter = 1]: ", '1');
        if ($pilihPasar === '0') { tampilBanner(); $langkah = 'durasi'; continue; }
        $pasar5d = $pilihPasar === '2' ? 'posisi' : 'sum';
        tampilBanner(); // bersihkan pilihan pasar yang sudah dipilih
        $langkah = 'mode';
    } elseif ($langkah === 'mode') {
        // Prediksi saja TIDAK perlu login/daftar (baru v2.5.3) —
        // data hasil game bersifat publik. Login/daftar hanya
        // diminta kalau memilih auto bet dan token belum ada.
        echo "\n\033[1;36mPILIH MODE:\033[0m\n";
        echo "  0. Kembali (pilih game)\n";
        echo "  1. Prediksi saja (tidak bertaruh)\n";
        echo "  2. Auto bet (prediksi + langsung bertaruh)\n";
        $pilihMode = tanya("Pilih mode [0/1/2, Enter = 1]: ", '1');
        if ($pilihMode === '0') { tampilBanner(); $langkah = $game === '5d' ? 'pasar' : ($game === 'wingo' ? 'pasarwingo' : 'game'); continue; }
        $mode = $pilihMode === '2' ? 'auto_bet' : 'predict_only';
        if ($mode === 'auto_bet' && ($userToken === '' || str_starts_with($userToken, 'ISI_'))) {
            echo "Auto bet perlu login DIDIHUB — login atau daftar dulu.\n";
            if (!mintaLogin()) {
                echo "Login gagal. Kalau mau isi manual, ambil user_token dari cookie luck_main_token.\n";
                exit(1);
            }
        }
        tampilBanner(); // bersihkan pilihan mode yang sudah dipilih
        if ($game === '5d' && $pasar5d === 'posisi') {
            // Posisi A-E: taruhan bergiliran tetap, tidak pakai strategi prediksi.
            $strategy = 'rotasi';
            $langkah = 'fiturwl';
            continue;
        }
        $langkah = 'strategi';
    } elseif ($langkah === 'strategi') {
        echo "\n\033[1;36mPILIH STRATEGI:\033[0m\n";
        echo "  0. Kembali (pilih mode)\n";
        echo "  1. Adaptive (backtest, pakai yang sedang akurat)\n";
        echo "  2. Trend (ikut mayoritas)\n";
        echo "  3. Reversal (streak 3x+ -> berbalik)\n";
        echo "  4. Follow (ikut streak 2x+)\n";
        echo "  5. Random (acak)\n";
        $pilihStrategi = tanya("Pilih strategi [0/1-5, Enter = 1]: ", '1');
        if ($pilihStrategi === '0') { tampilBanner(); $langkah = 'mode'; continue; }
        $daftarStrategi = ['1' => 'adaptive', '2' => 'trend', '3' => 'reversal', '4' => 'follow', '5' => 'random'];
        $strategy = $daftarStrategi[$pilihStrategi] ?? 'adaptive';
        tampilBanner(); // bersihkan pilihan strategi yang sudah dipilih
        $langkah = 'fiturwl';
    } else { // fiturwl
        // Fitur pola WL (baru v2.5.0): Auto Follow WL membalik bet
        // saja saat pola W/L cocok; Auto Reverse membalik prediksi
        // + bet sekaligus. List polanya dikelola di menu 8.
        echo "\n\033[1;36mFITUR POLA WL:\033[0m\n";
        echo "  0. Kembali\n";
        echo "  1. Auto Follow WL saja\n";
        echo "  2. Auto Reverse saja\n";
        echo "  3. Keduanya (Follow WL + Reverse)\n";
        $pilihFitur = tanya("Pilih fitur pola WL [0/1/2/3, Enter = mati]: ", '');
        if ($pilihFitur === '0') { tampilBanner(); $langkah = ($game === '5d' && $pasar5d === 'posisi') ? 'mode' : 'strategi'; continue; }
        $followWlAktif = ($pilihFitur === '1' || $pilihFitur === '3');
        $reverseWlAktif = ($pilihFitur === '2' || $pilihFitur === '3');
        tampilBanner(); // bersihkan pilihan fitur yang sudah dipilih
        if ($followWlAktif && count($listFollowWl) === 0) echo "Catatan: list Follow WL masih kosong — buat dulu di menu 8 (Kelola List Pola WL).\n";
        if ($reverseWlAktif && count($listReverseWl) === 0) echo "Catatan: list Reverse masih kosong — buat dulu di menu 8 (Kelola List Pola WL).\n";
        if (($game === 'x50' || $game === 'dice') && ($followWlAktif || $reverseWlAktif)) echo "Catatan: pola WL tidak membalik taruhan di X50/Dice (tidak ada lawan alaminya).\n";
        break;
    }
}
// Nominal + Martingale hanya ditanya kalau auto bet.
$martingale = false;
$martingaleMax = 7;
$martingaleMult = 2.0;
$targetProfit = 0;
$batasSaldoBawah = 0.0; // 0 = tidak ada batas (stop-loss mati)
if ($mode === 'auto_bet') {
    $jawabNominal = tanya("Nominal taruhan per ronde ($satuan) [Enter = $nominal]: ", (string)$nominal);
    $nominalBaru = (int)$jawabNominal;
    if ($nominalBaru > 0) $nominal = $nominalBaru;
    // Martingale selalu aktif — pilihan "1. Tidak (nominal tetap)"
    // sudah dihapus, jadi bot langsung menanyakan pengali + batas level.
    $martingale = true;
    $jawabMult = tanya("Pengali Martingale, misal 1 (tetap) / 1.5 / 1.7 / 2 / 2.5 [Enter = 2]: ", '2');
    $multBaru = (float)str_replace(',', '.', $jawabMult);
    if ($multBaru >= 1) $martingaleMult = $multBaru;
    if ($martingaleMult > 5) { $martingaleMult = 5.0; echo "Pengali dibatasi maksimal 5 demi keamanan.\n"; }
    $jawabMax = tanya("Batas maksimal lipat ganda, misal 7 [Enter = 7]: ", '7');
    $maxBaru = (int)$jawabMax;
    if ($maxBaru >= 2) $martingaleMax = $maxBaru;
    // Tanpa cap: batas level boleh berapa pun (sesuai permintaan).
    $prog = [];
    for ($i = 0; $i < $martingaleMax; $i++) $prog[] = (int)round($nominal * pow($martingaleMult, $i));
    echo "Progresi taruhan: " . implode(' -> ', $prog) . " -> kembali ke $nominal\n";
    if ($nominal < $minBet) {
        echo "Catatan: nominal $nominal di bawah minimum server ($minBet). Taruhan akan VIRTUAL sampai Martingale naik ke >= $minBet, baru betulan dikirim.\n";
    }
    // Target profit: bot berhenti sendiri kalau keuntungan sudah
    // mencapai target ini (dihitung dari modal awal). Enter = tanpa target.
    $jawabTarget = tanya("Target profit ($satuan, Enter = tanpa target): ", '0');
    $targetBaru = (float)str_replace(',', '.', $jawabTarget);
    if ($targetBaru > 0) $targetProfit = $targetBaru;
    // Batas saldo bawah (stop-loss): bot berhenti kalau saldo
    // (diamond + gold) sudah di bawah batas ini, dicek sebelum
    // taruhan dikirim. Enter = tidak ada batas.
    $jawabBatasBawah = tanya("Berhenti jika saldo di bawah ($satuan, Enter = tidak ada batas): ", '0');
    $batasBawahBaru = (float)str_replace(',', '.', $jawabBatasBawah);
    if ($batasBawahBaru > 0) $batasSaldoBawah = $batasBawahBaru;
    // Auto Parlay (baru v2.5.0): taruhan naik x pengali setiap
    // menang dari bet awal, sampai batas menang beruntun, lalu
    // balik nominal. Kalah -> Martingale kompensasi normal.
    $jawabParlay = tanya("Auto Parlay batas menang beruntun (Enter = mati, misal 3): ", '0');
    $parlayBaru = (int)$jawabParlay;
    if ($parlayBaru >= 2) {
        $autoParlayBatas = $parlayBaru;
        $progParlay = [];
        for ($i = 0; $i < $autoParlayBatas; $i++) $progParlay[] = (int)round($nominal * pow($martingaleMult, $i));
        echo "Auto Parlay AKTIF (batas $autoParlayBatas menang): " . implode(' -> ', $progParlay) . " -> kembali ke $nominal\n";
    } elseif ($parlayBaru === 1) {
        echo "Batas menang 1 = Auto Parlay mati (bet selalu balik nominal).\n";
    }
    tampilBanner(); // bersihkan pilihan nominal/Martingale/target yang sudah dipilih
}
$namaGame = ['wingo' => 'WinGo', 'x50' => 'X50', 'dice' => 'Dice', 'dt' => 'Dragon Tiger', '5d' => '5D Lotre', 'hilo' => 'HiLo'][$game];
$teksPasar = ($game === '5d') ? ' | Pasar: ' . (($pasar5d ?? 'sum') === 'posisi' ? 'Posisi A-E' : 'SUM') : (($game === 'wingo') ? ' | Pasar: ' . (['ukuran' => 'BIG/SMALL', 'empat' => 'BIG/SMALL/RED/GREEN', 'combo' => 'Combo ukuran+warna', 'angka' => 'Angka 0-9'][$pasarWingo ?? 'empat'] ?? 'BIG/SMALL/RED/GREEN') : '');
echo "\nGame: $namaGame$teksPasar | Mode: $mode | Strategi: $strategy | Nominal: $nominal $satuan";
if ($mode === 'auto_bet' && $martingale) echo " | Martingale: AKTIF (x" . sprintf('%g', $martingaleMult) . ", maks {$martingaleMax} level)";
if ($mode === 'auto_bet' && $autoParlayBatas > 0) echo " | Auto Parlay: batas $autoParlayBatas menang";
if ($followWlAktif || $reverseWlAktif) echo " | Pola WL: " . trim(($followWlAktif ? 'Follow ' : '') . ($reverseWlAktif ? 'Reverse' : ''));
if ($mode === 'auto_bet' && $targetProfit > 0) echo " | Target profit: $targetProfit $satuan";
if ($mode === 'auto_bet' && $batasSaldoBawah > 0) echo " | Berhenti jika saldo < $batasSaldoBawah $satuan";
echo "\n";
echo "Berhenti: Ctrl+C\n\n";

$lastHttp = 0;

function api(string $method, string $path, $data = null): ?array
{
    global $apiBase, $userToken, $origin, $ua, $lastHttp;
    $url = $apiBase . $path;
    $headers = [
        'Content-Type: application/json',
        'Accept: application/json, text/plain, */*',
        'Referer: ' . $origin . '/',
        'user_token: ' . $userToken,
        'User-Agent: ' . $ua,
    ];
    if ($method === 'POST') $headers[] = 'Origin: ' . $origin;
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 15);
    curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data ?? []));
    }
    $raw = curl_exec($ch);
    $lastHttp = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    if ($raw === false) {
        echo "Request gagal ($method $path): $err\n";
        return null;
    }
    // Endpoint taruhan X50/Dice membalas HTTP 200 dengan body KOSONG
    // kalau taruhan diterima (bukan JSON) — itu SUKSES, bukan gagal.
    // Kembalikan array kosong supaya pemanggil menganggapnya berhasil.
    if ($lastHttp === 200 && trim((string)$raw) === '') {
        return [];
    }
    $dec = json_decode($raw, true);
    if (!is_array($dec)) {
        echo "Balasan bukan JSON ($method $path, HTTP $lastHttp): " . substr((string)$raw, 0, 200) . "\n";
        return null;
    }
    return $dec;
}

// True kalau balasan /user/info benar-benar berisi data akun.
// Token DIDIHUB bisa mati tanpa HTTP 401: server membalas HTTP 200
// dengan errCode di body saat token tidak valid (misalnya setelah
// login baru di browser, sesi lama jadi tidak berlaku). Karena itu,
// yang dicek adalah apakah data akunnya benar-benar ada, bukan
// cuma status HTTP.
function infoAkunValid(?array $info): bool
{
    if ($info === null) return false;
    return isset($info['nickName']) || isset($info['data']['nickName'])
        || isset($info['gold']) || isset($info['data']['gold'])
        || isset($info['diamond']) || isset($info['data']['diamond']);
}

// True kalau balasan API menandakan token tidak valid: HTTP 401,
// atau ada errCode/code bukan 0 di body. null (gagal jaringan)
// bukan masalah token, jadi false.
function tokenBermasalah(?array $resp): bool
{
    global $lastHttp;
    if ($lastHttp === 401) return true;
    if ($resp === null) return false;
    $kode = (int)($resp['errCode'] ?? $resp['code'] ?? 0);
    return $kode !== 0;
}

// Saldo yang bisa dipakai bertaruh: WinGo = gold saja; X50/Dice =
// diamond + gold. Server mengambil diamond dulu, kekurangannya
// dari gold — sama seperti web (dialog taruhan di situs menghitung
// bagian diamond + bagian gold, dan tombol taruhan tetap aktif
// walau diamond 0 selama total saldo cukup). Karena itu bot
// berhenti hanya kalau diamond + gold sudah tidak cukup.
$saldoGold = 0.0;
function saldoTersedia(): float
{
    global $saldo, $saldoGold;
    // Semua game DIDIHUB memakai diamond dulu, kekurangannya dari
    // gold (sama seperti web) — jadi saldo yang tersedia adalah
    // diamond + gold. $saldo = diamond, $saldoGold = gold.
    return (float)$saldo + (float)$saldoGold;
}

// Tampilkan saldo saat ini + modal awal + perubahan +/- + progres
// target profit. Mengembalikan true kalau target profit tercapai
// (bot harus berhenti), false kalau lanjut.
// Tampil dalam DUA baris supaya tidak terpotong di layar HP:
//   SALDO: ... | +/-
//   Modal: ... | Target: ...
// (dipanggil setelah taruhan dikirim). Kalau $cetak false, hanya
// periksa apakah target tercapai tanpa mencetak (dipakai di akhir
// periode). Persentase target tidak ditampilkan.
function tampilSaldoTarget(bool $cetak = true): bool
{
    global $mode, $modalAwal, $targetProfit;
    // Prediksi saja: tidak ada teks SALDO/Modal (baru v2.5.3).
    if ($mode === 'predict_only') return false;
    $saldoSkrg = saldoTersedia();
    $perubahan = $saldoSkrg - $modalAwal;
    $tanda = $perubahan >= 0 ? '+' : '';
    $teksTarget = '-';
    if ($targetProfit > 0) {
        $teksTarget = number_format($targetProfit, 2, '.', '');
    }
    if ($cetak) {
        // +/- hijau kalau untung, merah kalau rugi (teks paling penting).
    $warnaPerubahan = $perubahan >= 0 ? "\033[1;32m" : "\033[1;31m";
    echo "\033[1;35mSALDO:\033[0m \033[1;37m" . number_format($saldoSkrg, 2, '.', '') . "\033[0m | +/-: $warnaPerubahan$tanda" . number_format($perubahan, 2, '.', '') . "\033[0m\n";
    echo "Modal: " . number_format($modalAwal, 2, '.', '') . " | Target: $teksTarget\n";
    }
    if ($mode === 'auto_bet' && $targetProfit > 0 && $perubahan >= $targetProfit) {
        echo "\033[1;32mTARGET PROFIT TERCAPAI! Saldo: " . number_format($saldoSkrg, 2, '.', '') . " | Modal: " . number_format($modalAwal, 2, '.', '') . " | Profit: $tanda" . number_format($perubahan, 2, '.', '') . ". Bot berhenti.\033[0m\n";
        return true;
    }
    return false;
}

// Batas saldo bawah (stop-loss): true kalau saldo (diamond + gold)
// sudah di bawah batas yang dipilih user — bot harus berhenti
// SEBELUM taruhan dikirim. 0 = tidak ada batas. Dicek tiap periode
// setelah saldo diperbarui, sebelum taruhan ditempatkan.
function saldoDiBawahBatas(): bool
{
    global $mode, $batasSaldoBawah;
    if ($mode !== 'auto_bet' || $batasSaldoBawah <= 0) return false;
    $saldoSkrg = saldoTersedia();
    if ($saldoSkrg < $batasSaldoBawah) {
        echo "\033[1;31mSALDO DI BAWAH BATAS! Saldo: " . number_format($saldoSkrg, 2, '.', '') . " | Batas bawah: " . number_format($batasSaldoBawah, 2, '.', '') . ". Bot berhenti.\033[0m\n";
        return true;
    }
    return false;
}

// Token habis (401): coba login ulang pakai email + sandi.
// Kalau berhasil, bot lanjut dengan token baru; kalau gagal, berhenti.
function tokenMati(): void
{
    global $mode, $userToken;
    if ($mode === 'predict_only') {
        // Prediksi saja tidak perlu login: token yang tidak valid
        // dibuang, data publik tetap bisa dibaca tanpa token.
        if ($userToken !== '') {
            $userToken = '';
            echo "Token tidak valid — dibuang, lanjut prediksi tanpa login.\n";
        }
        return;
    }
    echo "Token kedaluwarsa / tidak valid (HTTP 401).\n";
    echo "Coba login ulang pakai email + sandi.\n";
    if (mintaLogin()) {
        echo "Login baru berhasil, lanjut dengan token baru...\n";
        return;
    }
    echo "Login ulang gagal. Isi user_token manual dari cookie luck_main_token kalau mau.\n";
    exit(1);
}

// ---------- PREDIKSI ----------
// Ketiga fungsi di bawah mengembalikan LANGSUNG pilihannya
// (string), tanpa baris alasan — baris itu sudah dihapus dari tampilan.

// Prediksi WinGo 4 pilihan (baru v2.5.1): RED / GREEN / BIG /
// SMALL, dipilih SATU tiap ronde. Strategi yang sama dipakai di
// dua market biner — Warna (RED genap / GREEN ganjil) dan Ukuran
// (BIG 5-9 / SMALL 0-4) — lalu market yang sinyalnya lebih kuat
// yang dipertaruhkan, seperti HiLo/5D. Seri -> Ukuran didahulukan
// (odds 2x bersih, tanpa risiko ungu profit setengah).
// betNumber dari bundle game situs (game.65af2f8f.js, numberText +
// handleOdds): 10 = Red, 11 = Green, 20 = Small, 21 = Big.
// Angka 0 = merah+ungu, 5 = hijau+ungu: taruhan warna yang kena
// ungu dibayar 1.5x (profit setengah) dan ronde itu di-SKIP bot
// (tidak dihitung W/L, streak & taruhan berikutnya tetap).
function prediksiWingo(array $list, string $strategy, string $pasar = 'empat'): string
{
    // Pasar: 'ukuran' = BIG/SMALL saja; 'empat' = BIG/SMALL/RED/
    // GREEN pilih satu (sinyal terkuat); 'combo' = ukuran+warna
    // sekali bet (sr/sg/br/bg dari pilihan tiap market).
    $acak = $pasar === 'ukuran' ? ['big', 'small'] : ($pasar === 'combo' ? ['sr', 'sg', 'br', 'bg'] : ($pasar === 'angka' ? ['0', '1', '2', '3', '4', '5', '6', '7', '8', '9'] : ['red', 'green', 'big', 'small']));
    $warna = [];
    $ukuran = [];
    $angkaList = [];
    foreach ($list as $item) {
        $n = (int)($item['number'] ?? -1);
        if ($n < 0 || $n > 9) continue;
        $warna[] = ($n % 2 === 0) ? 'R' : 'G';
        $ukuran[] = $n >= 5 ? 'B' : 'S';
        $angkaList[] = $n;
    }
    if ($pasar === 'angka' && count($angkaList) > 0 && $strategy !== 'random') {
        return (string)prediksiAngkaWingo($angkaList, $strategy);
    }
    if (count($warna) === 0) return $acak[mt_rand(0, count($acak) - 1)];
    if ($strategy === 'random') return $acak[mt_rand(0, count($acak) - 1)];
    $a = prediksiBiner($warna, $strategy);
    $b = prediksiBiner($ukuran, $strategy);
    if ($pasar === 'ukuran') {
        return $b['pilih'] === 'B' ? 'big' : 'small';
    }
    if ($pasar === 'combo') {
        // Combo: pilihan ukuran + pilihan warna digabung.
        return ($b['pilih'] === 'B' ? 'b' : 's') . ($a['pilih'] === 'R' ? 'r' : 'g');
    }
    if ($a['skor'] > $b['skor']) {
        return $a['pilih'] === 'R' ? 'red' : 'green';
    }
    return $b['pilih'] === 'B' ? 'big' : 'small';
}

// Prediksi satu angka 0-9 (pasar 'angka', baru v2.5.4; odds 9x,
// betNumber = angkanya sendiri). $angkaList terbaru di depan.
// trend = angka tersering, reversal = angka paling lama tidak
// keluar, follow = angka hasil terakhir, adaptive = backtest
// ketiganya di riwayat yang sama lalu pakai yang paling akurat.
function prediksiAngkaWingo(array $angkaList, string $strategy): int
{
    $pilihStrategi = function (array $hist, string $strat): int {
        if ($strat === 'follow') return $hist[0];
        if ($strat === 'reversal') {
            $terbaik = 0; $jarakTerbaik = -1;
            for ($d = 0; $d <= 9; $d++) {
                $pos = array_search($d, $hist, true);
                $jarak = $pos === false ? count($hist) + 10 : $pos;
                if ($jarak > $jarakTerbaik) { $jarakTerbaik = $jarak; $terbaik = $d; }
            }
            return $terbaik;
        }
        // trend: tersering; seri -> yang paling baru keluar.
        $hitung = array_count_values($hist);
        $terbaik = $hist[0]; $maks = 0;
        foreach ($hist as $n) {
            if ($hitung[$n] > $maks) { $maks = $hitung[$n]; $terbaik = $n; }
        }
        return $terbaik;
    };
    if ($strategy !== 'adaptive') return $pilihStrategi($angkaList, $strategy);
    // Backtest tanpa mengintip masa depan: prediksi ronde k hanya
    // dari hasil SEBELUM ronde k (indeks > k, karena terbaru di depan).
    $skor = ['follow' => 0, 'trend' => 0, 'reversal' => 0];
    $uji = min(15, count($angkaList) - 5);
    for ($k = 0; $k < $uji; $k++) {
        $sebelum = array_slice($angkaList, $k + 1);
        foreach (array_keys($skor) as $strat) {
            if ($pilihStrategi($sebelum, $strat) === $angkaList[$k]) $skor[$strat]++;
        }
    }
    $terbaik = 'follow';
    foreach (['trend', 'reversal'] as $strat) {
        if ($skor[$strat] > $skor[$terbaik]) $terbaik = $strat;
    }
    return $pilihStrategi($angkaList, $terbaik);
}

// Nilai pilihan WinGo terhadap angka hasil:
// 'win' | 'loss' | 'skip' (taruhan warna kena angka ungu 0/5).
function nilaiWingo(string $pilih, int $angka): string
{
    if ($pilih === 'red') {
        if ($angka === 0) return 'skip';
        return ($angka % 2 === 0) ? 'win' : 'loss';
    }
    if ($pilih === 'green') {
        if ($angka === 5) return 'skip';
        return ($angka % 2 === 1) ? 'win' : 'loss';
    }
    if ($pilih === 'big') return $angka >= 5 ? 'win' : 'loss';
    if ($pilih === 'small') return $angka <= 4 ? 'win' : 'loss';
    if (ctype_digit($pilih)) return (int)$pilih === $angka ? 'win' : 'loss'; // pasar angka 0-9
    // Combo ukuran+warna (odds situs: S/R & B/G 3x karena 3 angka
    // termasuk ungu, S/G & B/R 4.5x karena 2 angka). Tidak ada skip.
    $setCombo = ['sr' => [0, 2, 4], 'sg' => [1, 3], 'br' => [6, 8], 'bg' => [5, 7, 9]];
    return in_array($angka, $setCombo[$pilih] ?? [], true) ? 'win' : 'loss';
}

// Warna hasil X50 dari nama segmen ("blue-7" -> "blue", "gold" -> "gold").
function warnaHasil(?string $nama): string
{
    if ($nama === null || $nama === '') return '';
    $w = strtolower(explode('-', $nama)[0]);
    return in_array($w, ['blue', 'red', 'green', 'gold'], true) ? $w : '';
}

// Prediksi warna X50 dari riwayat hasil (terbaru dulu).
// $list = items dengan resultBoxStuffName. Mengembalikan warna.
function prediksiX50(array $list, string $strategy): string
{
    $warna = ['blue', 'red', 'green', 'gold'];
    $hasil = [];
    foreach ($list as $item) {
        $w = warnaHasil((string)($item['resultBoxStuffName'] ?? $item['betNumber'] ?? $item['result'] ?? ''));
        if ($w !== '') $hasil[] = $w;
    }
    if (count($hasil) === 0) return $warna[mt_rand(0, 3)];
    if ($strategy === 'random') return $warna[mt_rand(0, 3)];
    // Warna terbanyak (mayoritas) + streak warna yang sama.
    $hitung = array_count_values($hasil);
    arsort($hitung);
    $mayoritas = (string)array_key_first($hitung);
    $streak = 1;
    for ($i = 1; $i < count($hasil); $i++) {
        if ($hasil[$i] === $hasil[0]) $streak++;
        else break;
    }
    // Satu prediksi "apa yang akan dipilih strategi X" dari data lama.
    // Dipakai adaptive untuk backtest.
    $pilihStrategi = static function (array $h, string $s): string {
        $st = 1;
        for ($i = 1; $i < count($h); $i++) {
            if ($h[$i] === $h[0]) $st++;
            else break;
        }
        $ht = array_count_values($h);
        arsort($ht);
        $may = (string)array_key_first($ht);
        if ($s === 'trend') return $may;
        if ($s === 'follow') return $st >= 2 ? $h[0] : $may;
        // reversal: streak panjang -> warna terbanyak SELAIN warna streak
        if ($st >= 3) {
            foreach ($ht as $w => $c) {
                if ($w !== $h[0]) return (string)$w;
            }
        }
        return $may;
    };
    if ($strategy === 'trend') return $mayoritas;
    if ($strategy === 'follow') {
        if ($streak >= 2) return $hasil[0];
        return $mayoritas;
    }
    if ($strategy === 'adaptive') {
        // Backtest 15 ronde terakhir: untuk tiap ronde lama, apa yang
        // akan diprediksi reversal, trend & follow dari data SEBELUM
        // ronde itu, lalu pakai yang akurasinya lebih bagus saat ini.
        // 'follow' ikut diuji supaya saat ada streak panjang, adaptive
        // bisa pindah mengikut streak, bukan terus melawan/mayoritas lama.
        $uji = min(15, count($hasil) - 1);
        $skorRev = 0;
        $skorTren = 0;
        $skorFollow = 0;
        $jml = 0;
        for ($i = 0; $i < $uji; $i++) {
            $lama = array_slice($hasil, $i + 1);
            if (count($lama) < 3) continue;
            if ($pilihStrategi($lama, 'reversal') === $hasil[$i]) $skorRev++;
            if ($pilihStrategi($lama, 'trend') === $hasil[$i]) $skorTren++;
            if ($pilihStrategi($lama, 'follow') === $hasil[$i]) $skorFollow++;
            $jml++;
        }
        if ($jml === 0) return $mayoritas;
        // Pemenang = skor tertinggi; kalau seri, follow didahulukan
        // (supaya streak panjang langsung diikuti), lalu trend.
        $pemenang = 'trend';
        $skorTerbaik = $skorTren;
        if ($skorRev > $skorTerbaik) { $pemenang = 'reversal'; $skorTerbaik = $skorRev; }
        if ($skorFollow >= $skorTerbaik) { $pemenang = 'follow'; $skorTerbaik = $skorFollow; }
        return $pilihStrategi($hasil, $pemenang);
    }
    // reversal (bawaan): streak panjang => warna lain yang paling sering.
    if ($streak >= 3) {
        foreach ($hitung as $w => $c) {
            if ($w !== $hasil[0]) return (string)$w;
        }
    }
    return $mayoritas;
}

// Warna latar ANSI untuk nama warna X50.
function warnaLatar(string $warna): string
{
    $peta = ['blue' => "\033[44m", 'red' => "\033[41m", 'green' => "\033[42m", 'gold' => "\033[43m"];
    return $peta[$warna] ?? "\033[47m";
}

// Muka-muka dadu dari satu nama hasil Dice ("5,1,3" -> ['5','1','3']).
// Dice memakai TIGA dadu per ronde, jadi satu hasil berisi 3 muka.
// Format satu muka ("3") juga didukung.
function mukaHasil(?string $nama): array
{
    if ($nama === null || $nama === '') return [];
    $out = [];
    foreach (explode(',', strtolower(trim($nama))) as $bagian) {
        $bagian = trim($bagian);
        if ($bagian === '') continue;
        if (preg_match('/([1-6])/', $bagian, $m)) $out[] = $m[1];
        else $out[] = $bagian;
    }
    return $out;
}

// Prediksi SATU muka dadu (1-6) dari riwayat hasil Dice (terbaru dulu).
// $list = items dengan resultBoxStuffName "5,1,3". Satu ronde = 3 dadu.
// Taruhan menang kalau muka yang diprediksi muncul di SALAH SATU
// dari 3 dadu hasil, jadi statistik dihitung dari SEMUA dadu:
// mayoritas = muka paling sering muncul di 20 ronde terakhir
// (60 dadu); streak muka = muka yang muncul di ronde-ronde
// beruntun (di dadu mana saja). Mengembalikan muka ('1'..'6').
function prediksiDice(array $list, string $strategy): string
{
    $muka = ['1', '2', '3', '4', '5', '6'];
    $rondes = [];
    foreach ($list as $item) {
        $m = mukaHasil((string)($item['resultBoxStuffName'] ?? $item['betNumber'] ?? $item['result'] ?? ''));
        if (count($m) > 0) $rondes[] = $m;
    }
    if (count($rondes) === 0) return $muka[mt_rand(0, 5)];
    if ($strategy === 'random') return $muka[mt_rand(0, 5)];
    // Frekuensi semua dadu + streak tiap muka (ronde beruntun).
    $hitung = [];
    foreach ($rondes as $r) {
        foreach ($r as $f) $hitung[$f] = ($hitung[$f] ?? 0) + 1;
    }
    arsort($hitung);
    $mayoritas = (string)array_key_first($hitung);
    $streakMuka = [];
    foreach ($muka as $f) {
        $st = 0;
        foreach ($rondes as $r) {
            if (in_array($f, $r, true)) $st++;
            else break;
        }
        $streakMuka[$f] = $st;
    }
    arsort($streakMuka);
    $streakFace = (string)array_key_first($streakMuka);
    $streak = (int)$streakMuka[$streakFace];
    // Satu prediksi "apa yang akan dipilih strategi X" dari data lama.
    // Dipakai adaptive untuk backtest. $r = daftar ronde (terbaru dulu).
    $pilihStrategi = static function (array $r, string $s): string {
        $ht = [];
        foreach ($r as $ronde) {
            foreach ($ronde as $f) $ht[$f] = ($ht[$f] ?? 0) + 1;
        }
        arsort($ht);
        $may = (string)array_key_first($ht);
        $stMuka = [];
        foreach (['1', '2', '3', '4', '5', '6'] as $f) {
            $st = 0;
            foreach ($r as $ronde) {
                if (in_array($f, $ronde, true)) $st++;
                else break;
            }
            $stMuka[$f] = $st;
        }
        arsort($stMuka);
        $stFace = (string)array_key_first($stMuka);
        $st = (int)$stMuka[$stFace];
        if ($s === 'trend') return $may;
        if ($s === 'follow') return $st >= 2 ? $stFace : $may;
        // reversal: streak panjang -> muka terbanyak SELAIN muka streak
        if ($st >= 3) {
            foreach ($ht as $w => $c) {
                if ($w !== $stFace) return (string)$w;
            }
        }
        return $may;
    };
    if ($strategy === 'trend') return $mayoritas;
    if ($strategy === 'follow') {
        if ($streak >= 2) return $streakFace;
        return $mayoritas;
    }
    if ($strategy === 'adaptive') {
        // Backtest 15 ronde terakhir: untuk tiap ronde lama, apa yang
        // akan diprediksi reversal, trend & follow dari data SEBELUM
        // ronde itu; benar kalau muka prediksi muncul di 3 dadu
        // ronde itu. Lalu pakai yang akurasinya lebih bagus saat ini.
        // 'follow' ikut diuji supaya saat ada streak panjang, adaptive
        // bisa pindah mengikut streak, bukan terus melawan/mayoritas lama.
        $uji = min(15, count($rondes) - 1);
        $skorRev = 0;
        $skorTren = 0;
        $skorFollow = 0;
        $jml = 0;
        for ($i = 0; $i < $uji; $i++) {
            $lama = array_slice($rondes, $i + 1);
            if (count($lama) < 3) continue;
            if (in_array($pilihStrategi($lama, 'reversal'), $rondes[$i], true)) $skorRev++;
            if (in_array($pilihStrategi($lama, 'trend'), $rondes[$i], true)) $skorTren++;
            if (in_array($pilihStrategi($lama, 'follow'), $rondes[$i], true)) $skorFollow++;
            $jml++;
        }
        if ($jml === 0) return $mayoritas;
        // Pemenang = skor tertinggi; kalau seri, follow didahulukan
        // (supaya streak panjang langsung diikuti), lalu trend.
        $pemenang = 'trend';
        $skorTerbaik = $skorTren;
        if ($skorRev > $skorTerbaik) { $pemenang = 'reversal'; $skorTerbaik = $skorRev; }
        if ($skorFollow >= $skorTerbaik) { $pemenang = 'follow'; $skorTerbaik = $skorFollow; }
        return $pilihStrategi($rondes, $pemenang);
    }
    // reversal (bawaan): streak panjang => muka lain yang paling sering.
    if ($streak >= 3) {
        foreach ($hitung as $w => $c) {
            if ($w !== $streakFace) return (string)$w;
        }
    }
    return $mayoritas;
}

// Nilai kartu Dragon Tiger: A=14, K=13, Q=12, J=11, Joker=15,
// angka apa adanya. Format kartu dari server "club-7" (suit-rank)
// atau "7♠" (rank + suit di akhir) — keduanya diterima.
function kartuDt(string $kode): int
{
    $kode = trim($kode);
    // Format "club-7": ambil bagian setelah "-" terakhir (rank-nya).
    if (strpos($kode, '-') !== false) {
        $bagian = explode('-', $kode);
        $kode = end($bagian);
    }
    $kode = strtoupper(trim($kode));
    // Buang suit di akhir (s/h/d/c atau simbol ♠♥♦♣) untuk format "7♠".
    $kode = preg_replace('/[SHDC♠♥♦♣]$/u', '', $kode);
    $kode = trim((string)$kode);
    $map = ['A' => 14, 'K' => 13, 'Q' => 12, 'J' => 11, 'JOKER' => 15];
    if (isset($map[$kode])) return $map[$kode];
    if (is_numeric($kode)) return (int)$kode;
    return 0;
}

// Pemenang satu ronde Dragon Tiger dari nama hasil server.
// Mengembalikan '0' (Dragon), '1' (Tiger), '2' (Tie), atau ''
// kalau tidak dikenal. Format dari server (tertangkap 9 Des 2026):
// "club-7,club-4" — dua kartu dipisah koma, masing-masing
// "suit-rank" (kartu pertama = Naga, kedua = Harimau). Parser
// juga menerima kata ("dragon"/"tiger"/"tie") atau dua kartu
// dipisah "-": "K-A", "13-12".
function hasilDt(?string $nama): string
{
    if ($nama === null) return '';
    $kecil = strtolower(trim($nama));
    if ($kecil === '') return '';
    if (strpos($kecil, 'dragon') !== false) return '0';
    if (strpos($kecil, 'tiger') !== false) return '1';
    if (strpos($kecil, 'tie') !== false) return '2';
    $bagi = preg_split('/[\s,;]+/', trim($nama));
    if (!is_array($bagi) || count($bagi) !== 2) {
        // Format alternatif: dua kartu dipisah "-": "K-A", "13-12".
        $bagi = explode('-', trim($nama));
    }
    if (is_array($bagi) && count($bagi) === 2) {
        $d = kartuDt($bagi[0]);
        $t = kartuDt($bagi[1]);
        if ($d > 0 && $t > 0) {
            if ($d > $t) return '0';
            if ($d < $t) return '1';
            return '2';
        }
    }
    return '';
}

// Nama tampilan pilihan Dragon Tiger ('0'/'1'/'2').
function namaDt(string $pilih): string
{
    return ['0' => 'DRAGON', '1' => 'TIGER', '2' => 'TIE'][$pilih] ?? $pilih;
}

// Prediksi Dragon Tiger dari riwayat hasil terakhir (list
// hasil terbaru dulu). Strategi: adaptive (backtest reversal
// vs trend vs follow), trend, reversal, follow, random.
// Sama polanya dengan prediksiX50, hanya pilihannya 3:
// '0' Dragon (2x), '1' Tiger (2x), '2' Tie (9x).
function prediksiDt(array $list, string $strategy): string
{
    $pilihan = ['0', '1', '2'];
    $hasil = [];
    foreach ($list as $item) {
        $w = hasilDt((string)($item['resultBoxStuffName'] ?? $item['betNumber'] ?? $item['result'] ?? ''));
        if ($w !== '') $hasil[] = $w;
    }
    if (count($hasil) === 0) return $pilihan[mt_rand(0, 2)];
    if ($strategy === 'random') return $pilihan[mt_rand(0, 2)];
    // Pemenang terbanyak (mayoritas) + streak pemenang yang sama.
    $hitung = array_count_values($hasil);
    arsort($hitung);
    $mayoritas = (string)array_key_first($hitung);
    $streak = 1;
    for ($i = 1; $i < count($hasil); $i++) {
        if ($hasil[$i] === $hasil[0]) $streak++;
        else break;
    }
    // Satu prediksi "apa yang akan dipilih strategi X" dari data lama.
    // Dipakai adaptive untuk backtest.
    $pilihStrategi = static function (array $h, string $s): string {
        $st = 1;
        for ($i = 1; $i < count($h); $i++) {
            if ($h[$i] === $h[0]) $st++;
            else break;
        }
        $ht = array_count_values($h);
        arsort($ht);
        $may = (string)array_key_first($ht);
        if ($s === 'trend') return $may;
        if ($s === 'follow') return $st >= 2 ? $h[0] : $may;
        // reversal: streak panjang -> pemenang terbanyak SELAIN pemenang streak
        if ($st >= 3) {
            foreach ($ht as $w => $c) {
                if ($w !== $h[0]) return (string)$w;
            }
        }
        return $may;
    };
    if ($strategy === 'trend') return $mayoritas;
    if ($strategy === 'follow') {
        if ($streak >= 2) return $hasil[0];
        return $mayoritas;
    }
    if ($strategy === 'adaptive') {
        // Backtest 15 ronde terakhir: untuk tiap ronde lama, apa yang
        // akan diprediksi reversal, trend & follow dari data SEBELUM
        // ronde itu, lalu pakai yang akurasinya lebih bagus saat ini.
        $uji = min(15, count($hasil) - 1);
        $skorRev = 0;
        $skorTren = 0;
        $skorFollow = 0;
        $jml = 0;
        for ($i = 0; $i < $uji; $i++) {
            $lama = array_slice($hasil, $i + 1);
            if (count($lama) < 3) continue;
            if ($pilihStrategi($lama, 'reversal') === $hasil[$i]) $skorRev++;
            if ($pilihStrategi($lama, 'trend') === $hasil[$i]) $skorTren++;
            if ($pilihStrategi($lama, 'follow') === $hasil[$i]) $skorFollow++;
            $jml++;
        }
        if ($jml === 0) return $mayoritas;
        // Pemenang = skor tertinggi; kalau seri, follow didahulukan
        // (supaya streak panjang langsung diikuti), lalu trend.
        $pemenang = 'trend';
        $skorTerbaik = $skorTren;
        if ($skorRev > $skorTerbaik) { $pemenang = 'reversal'; $skorTerbaik = $skorRev; }
        if ($skorFollow >= $skorTerbaik) { $pemenang = 'follow'; $skorTerbaik = $skorFollow; }
        return $pilihStrategi($hasil, $pemenang);
    }
    // reversal (bawaan): streak panjang => pemenang lain yang paling sering.
    if ($streak >= 3) {
        foreach ($hitung as $w => $c) {
            if ($w !== $hasil[0]) return (string)$w;
        }
    }
    return $mayoritas;
}

// Jumlah 5 angka 5D dari nama hasil server ("9,1,7,2,3").
// Mengembalikan null kalau tidak bisa dibaca.
// Ambil 5 angka hasil 5D sebagai array, atau null kalau format tidak dikenal.
function angka5d(?string $nama): ?array
{
    if ($nama === null) return null;
    $bagi = preg_split('/[\s,;]+/', trim($nama));
    if (!is_array($bagi) || count($bagi) !== 5) return null;
    $angka = [];
    foreach ($bagi as $d) {
        if (!is_numeric(trim($d))) return null;
        $angka[] = (int)trim($d);
    }
    return $angka;
}

function sum5d(?string $nama): ?int
{
    $angka = angka5d($nama);
    if ($angka === null) return null;
    return array_sum($angka);
}

// Satu prediksi biner dari riwayat (terbaru dulu):
// $h berisi dua simbol (misal 'H'/'L', 'O'/'E', 'R'/'B', 'N'/'F').
// Mengembalikan ['pilih' => sisi yang dipilih, 'skor' => kekuatan
// sinyal] — skor dipakai membandingkan dua market biner.
function prediksiBiner(array $h, string $s): array
{
    $st = 1;
    for ($i = 1; $i < count($h); $i++) {
        if ($h[$i] === $h[0]) $st++;
        else break;
    }
    $ht = array_count_values($h);
    arsort($ht);
    $may = (string)array_key_first($ht);
    // Satu prediksi "apa yang akan dipilih strategi X" dari data lama.
    $pilihStrategi = static function (array $hh, string $ss): string {
        $stt = 1;
        for ($i = 1; $i < count($hh); $i++) {
            if ($hh[$i] === $hh[0]) $stt++;
            else break;
        }
        $htt = array_count_values($hh);
        arsort($htt);
        $mayy = (string)array_key_first($htt);
        if ($ss === 'trend') return $mayy;
        if ($ss === 'follow') return $stt >= 2 ? $hh[0] : $mayy;
        // reversal: streak panjang -> sisi lain (biner, hanya ada 1 sisi lain)
        if ($stt >= 3) {
            foreach ($htt as $w => $c) {
                if ($w !== $hh[0]) return (string)$w;
            }
        }
        return $mayy;
    };
    if ($s === 'trend') return ['pilih' => $may, 'skor' => (int)$ht[$may]];
    if ($s === 'follow') {
        if ($st >= 2) return ['pilih' => $h[0], 'skor' => $st];
        return ['pilih' => $may, 'skor' => (int)$ht[$may]];
    }
    if ($s === 'adaptive') {
        // Backtest 15 ronde terakhir di market ini.
        $uji = min(15, count($h) - 1);
        $skorRev = 0;
        $skorTren = 0;
        $skorFollow = 0;
        $jml = 0;
        for ($i = 0; $i < $uji; $i++) {
            $lama = array_slice($h, $i + 1);
            if (count($lama) < 3) continue;
            if ($pilihStrategi($lama, 'reversal') === $h[$i]) $skorRev++;
            if ($pilihStrategi($lama, 'trend') === $h[$i]) $skorTren++;
            if ($pilihStrategi($lama, 'follow') === $h[$i]) $skorFollow++;
            $jml++;
        }
        if ($jml === 0) return ['pilih' => $may, 'skor' => (int)$ht[$may]];
        $pemenang = 'trend';
        $skorTerbaik = $skorTren;
        if ($skorRev > $skorTerbaik) { $pemenang = 'reversal'; $skorTerbaik = $skorRev; }
        if ($skorFollow >= $skorTerbaik) { $pemenang = 'follow'; $skorTerbaik = $skorFollow; }
        return ['pilih' => $pilihStrategi($h, $pemenang), 'skor' => $skorTerbaik];
    }
    // reversal (bawaan): streak panjang => sisi lain.
    if ($st >= 3) {
        foreach ($ht as $w => $c) {
            if ($w !== $h[0]) return ['pilih' => (string)$w, 'skor' => $st];
        }
    }
    return ['pilih' => $may, 'skor' => (int)$ht[$may]];
}

// Prediksi 5D SUM dari riwayat hasil terakhir (list hasil terbaru
// dulu). Hanya main di tab SUM: bot memilih SATU dari 4 taruhan —
// HIGH (13), LOW (12), ODD (11), EVEN (10), semua 2x. Caranya:
// strategi yang sama dipakai di dua market biner (High/Low dan
// Odd/Even), lalu market yang sinyalnya lebih kuat yang dipakai.
// Seri -> High/Low didahulukan.
function prediksi5d(array $list, string $strategy): string
{
    $acak = ['10', '11', '12', '13'];
    $sums = [];
    foreach ($list as $item) {
        $s = sum5d((string)($item['resultBoxStuffName'] ?? $item['betNumber'] ?? $item['result'] ?? ''));
        if ($s !== null) $sums[] = $s;
    }
    if (count($sums) === 0) return $acak[mt_rand(0, 3)];
    if ($strategy === 'random') return $acak[mt_rand(0, 3)];
    $hl = [];
    $oe = [];
    foreach ($sums as $s) {
        $hl[] = $s >= 23 ? 'H' : 'L';
        $oe[] = ($s % 2 === 1) ? 'O' : 'E';
    }
    $a = prediksiBiner($hl, $strategy);
    $b = prediksiBiner($oe, $strategy);
    $pilih = ($b['skor'] > $a['skor']) ? $b : $a;
    $peta = ['H' => '13', 'L' => '12', 'O' => '11', 'E' => '10'];
    return $peta[$pilih['pilih']] ?? $acak[mt_rand(0, 3)];
}

// Nama tampilan taruhan 5D SUM ('10'/'11'/'12'/'13').
function nama5d(string $pilih): string
{
    return ['13' => 'HIGH', '12' => 'LOW', '11' => 'ODD', '10' => 'EVEN'][$pilih] ?? $pilih;
}

// Parse satu kartu HiLo ("hearts-4", "spades-Q", "JOKER") menjadi
// ['warna' => 'R'/'B'/'J', 'rank' => '2'..'9'/'J'/'Q'/'K'/'A'/'JOKER'].
// Warna: hearts/diamonds = merah, spades/clubs = hitam.
// Mengembalikan null kalau format tidak dikenal.
function kartuHilo(?string $nama): ?array
{
    if ($nama === null) return null;
    $n = trim($nama);
    if (strtoupper($n) === 'JOKER') return ['warna' => 'J', 'rank' => 'JOKER'];
    $bagi = explode('-', $n);
    if (count($bagi) !== 2) return null;
    $suit = strtolower(trim($bagi[0]));
    $rank = strtoupper(trim($bagi[1]));
    if ($suit === 'hearts' || $suit === 'diamonds') $warna = 'R';
    elseif ($suit === 'spades' || $suit === 'clubs') $warna = 'B';
    else return null;
    if (!in_array($rank, ['2', '3', '4', '5', '6', '7', '8', '9', 'J', 'Q', 'K', 'A'], true)) return null;
    return ['warna' => $warna, 'rank' => $rank];
}

// Prediksi HiLo dari riwayat hasil terakhir (list kartu terbaru dulu).
// Pilihan taruhan hanya Warna (RED/BLACK 2x) dan J,Q,K,A (3x) —
// 2~9 dihapus v2.4.5 atas permintaan user. Dua market biner —
// Warna (RED/BLACK) dan Kelompok angka (2~9 vs J,Q,K,A) — strategi
// yang sama dipakai di keduanya. J,Q,K,A hanya dipilih kalau
// sinyal kelompok angka lebih kuat dari sinyal warna DAN mengarah
// ke J,Q,K,A; selain itu pilihan warna yang dipakai. Joker
// dilewati (bukan keduanya).
// Mengembalikan kunci taruhan: 'red' / 'black' / 'face'.
function prediksiHilo(array $list, string $strategy): string
{
    global $hiloWarnaCadangan;
    $acak = ['red', 'black', 'face'];
    $warna = [];
    $angka = [];
    foreach ($list as $item) {
        $k = kartuHilo((string)($item['resultBoxStuffName'] ?? $item['betNumber'] ?? $item['result'] ?? ''));
        if ($k === null || $k['warna'] === 'J') continue;
        $warna[] = $k['warna'];
        $angka[] = in_array($k['rank'], ['J', 'Q', 'K', 'A'], true) ? 'F' : 'N';
    }
    if (count($warna) === 0) return $acak[mt_rand(0, 2)];
    if ($strategy === 'random') return $acak[mt_rand(0, 2)];
    $a = prediksiBiner($warna, $strategy);
    $b = prediksiBiner($angka, $strategy);
    // Warna pilihan strategi disimpan sebagai cadangan: lawan
    // J,Q,K,A kalau bet/prediksi dibalik pola WL.
    $hiloWarnaCadangan = $a['pilih'] === 'R' ? 'red' : 'black';
    // J,Q,K,A hanya kalau sinyal kelompok angka menang dan
    // mengarah ke J,Q,K,A; selain itu warna (RED/BLACK).
    if ($b['skor'] > $a['skor'] && $b['pilih'] === 'F') {
        return 'face';
    }
    return $a['pilih'] === 'R' ? 'red' : 'black';
}

// Warna bola WinGo dari angkanya: 0/5 ungu, genap merah, ganjil hijau.
function warnaBola(int $angka): string
{
    if ($angka === 0 || $angka === 5) return "\033[45m"; // ungu
    if ($angka % 2 === 0) return "\033[41m";             // merah
    return "\033[42m";                                   // hijau
}

// ---------- TARUHAN ----------
// Mengirim taruhan betulan ke server — atau mencatatnya VIRTUAL
// kalau nominal masih di bawah minimum server ($minBet = 1000).
// Mengembalikan: 'terkirim' | 'virtual' | 'ditolak' | 'gagal'.
// 'virtual' dan 'ditolak' BUKAN akhir ronde: bot tetap menunggu
// hasil dan menilai prediksi, supaya streak (dan Martingale)
// tetap berjalan sampai taruhan mencapai minimum dan betulan terkirim.
function kirimTaruhan(string $game, int $roundId, string $period, string $pilih, int $taruhan): string
{
    global $minBet, $type, $type5d, $warnaTaruhan, $lastHttp, $tab5d, $hiloTaruhan;
    if ($taruhan < $minBet) {
        return 'virtual';
    }
    if ($game === 'wingo') {
        // betNumber: 10 = RED, 11 = GREEN, 20 = SMALL, 21 = BIG,
        // combo 30 = S/R, 31 = B/R, 32 = S/G, 33 = B/G
        // (dari bundle game situs, lihat prediksiWingo).
        $bet = api('POST', '/lottery/bet', [
            'betAmount' => $taruhan,
            'betNumber' => ctype_digit($pilih) ? (int)$pilih : (['red' => 10, 'green' => 11, 'small' => 20, 'big' => 21, 'sr' => 30, 'br' => 31, 'sg' => 32, 'bg' => 33][$pilih] ?? 20),
            'roundId' => $roundId,
            'period' => $period,
            'gameId' => $type,
            'balanceType' => 'gold',
        ]);
        $label = ctype_digit($pilih) ? 'ANGKA ' . $pilih : (['sr' => 'S/R', 'sg' => 'S/G', 'br' => 'B/R', 'bg' => 'B/G'][$pilih] ?? strtoupper($pilih));
        $satuan = 'koin';
    } elseif ($game === 'x50') {
        $bet = api('POST', '/multi/x50/129/bet', [
            'roundId' => $roundId,
            'balanceType' => 'diamond',
            'bets' => [['betAmount' => $taruhan, 'betStuffInBoxId' => $warnaTaruhan[$pilih]['id']]],
        ]);
        $label = strtoupper($pilih);
        $satuan = 'diamond';
    } elseif ($game === 'dice') {
        $bet = api('POST', '/multi/dice/130/bet', [
            'roundId' => $roundId,
            'bets' => [['betAmount' => $taruhan, 'betSymbol' => (int)$pilih]],
        ]);
        $label = $pilih;
        $satuan = 'diamond';
    } elseif ($game === '5d') {
        // Tab 5 = SUM, tab 0-4 = posisi A-E. betSymbol "TAB#bet<N>",
        // N = 13 High, 12 Low, 11 Odd, 10 Even (sama di semua tab).
        // $tab5d diatur tiap periode oleh jalankan5d (default 5 = SUM).
        $tab = $tab5d ?? 5;
        $bet = api('POST', "/multi/5d/$type5d/bet", [
            'roundId' => $roundId,
            'balanceType' => 'gold',
            'period' => $period,
            'gameId' => $type5d,
            'bets' => [['betAmount' => $taruhan, 'betSymbol' => $tab . '#bet' . $pilih]],
        ]);
        $namaOpsi = ['13' => 'HIGH', '12' => 'LOW', '11' => 'ODD', '10' => 'EVEN'][$pilih] ?? $pilih;
        $label = $tab === 5 ? $namaOpsi : (['A', 'B', 'C', 'D', 'E'][$tab] ?? '') . ' ' . $namaOpsi;
        $satuan = 'koin';
    } elseif ($game === 'hilo') {
        // HiLo (gameId 127): taruhan pakai betStuffInBoxId dari
        // /multi/roulette/127/stuff (seperti X50). balanceType gold
        // (server ambil diamond dulu, gold menutupi kekurangan).
        $bet = api('POST', '/multi/hilo/127/bet', [
            'roundId' => $roundId,
            'balanceType' => 'gold',
            'period' => $period,
            'gameId' => 127,
            'bets' => [['betAmount' => $taruhan, 'betStuffInBoxId' => $hiloTaruhan[$pilih]['id'], 'stuffName' => $hiloTaruhan[$pilih]['nama']]],
        ]);
        $label = ['red' => 'RED', 'black' => 'BLACK', 'face' => 'J,Q,K,A'][$pilih] ?? $pilih;
        $satuan = 'diamond';
    } else { // dt
        $bet = api('POST', '/multi/td/134/bet', [
            'roundId' => $roundId,
            'balanceType' => 'diamond',
            'bets' => [['betAmount' => $taruhan, 'betSymbol' => 'bet' . $pilih]],
        ]);
        $label = ['0' => 'DRAGON', '1' => 'TIGER', '2' => 'TIE'][$pilih] ?? $pilih;
        $satuan = 'diamond';
    }
    if ($bet === null) {
        if ($lastHttp === 401) tokenMati();
        echo "\033[1;31mTaruhan gagal (tidak ada balasan dari server).\033[0m\n";
        return 'gagal';
    }
    if ($lastHttp === 401) tokenMati();
    $errCode = (int)($bet['errCode'] ?? 0);
    $betGagal = $lastHttp !== 200 || $errCode !== 0 || (isset($bet['success']) && $bet['success'] === false);
    if ($betGagal) {
        echo "\033[1;31mTaruhan ditolak: " . ($bet['errMsg'] ?? $bet['msg'] ?? "HTTP $lastHttp errCode $errCode") . "\033[0m\n";
        return 'ditolak';
    }
    echo "\033[1;32mBet: $label $taruhan $satuan | Terkirim\033[0m\n";
    return 'terkirim';
}

// ---------- MULAI: cek login + saldo ----------
// Token bisa mati tanpa HTTP 401: DIDIHUB membalas HTTP 200 dengan
// errCode di body saat token tidak valid (misalnya setelah login
// baru di browser, sesi lama jadi tidak berlaku). Karena itu,
// yang dicek adalah apakah data akunnya benar-benar ada.
if ($game === 'wingo') {
    echo "==============================================\n";
    echo "DIDIHUB WinGo - bot (user_token, tanpa signature)\n";
    echo " type: $type | nominal: $nominal koin\n";
    echo "==============================================\n\n";
} elseif ($game === 'x50') {
    echo "==============================================\n";
    echo "DIDIHUB X50 - bot (user_token, tanpa signature)\n";
    echo " gameId: 129 | nominal: $nominal diamond\n";
    echo "==============================================\n\n";
} elseif ($game === 'dice') {
    echo "==============================================\n";
    echo "DIDIHUB DICE - bot (user_token, tanpa signature)\n";
    echo " gameId: 130 | nominal: $nominal diamond\n";
    echo "==============================================\n\n";
} elseif ($game === 'dt') {
    echo "==============================================\n";
    echo "DIDIHUB DRAGON TIGER - bot (user_token, tanpa signature)\n";
    echo " gameId: 134 | nominal: $nominal diamond\n";
    echo "==============================================\n\n";
} else {
    echo "==============================================\n";
    echo "DIDIHUB 5D LOTRE (SUM) - bot (user_token, tanpa signature)\n";
    echo " gameId: $type5d | nominal: $nominal koin\n";
    echo "==============================================\n\n";
}

$nick = '-';
$saldo = 0.0;
$saldoGold = 0.0;
$modalAwal = 0.0;
if ($mode === 'auto_bet') {
    // Info akun/saldo/modal hanya untuk auto bet. Prediksi saja
    // jalan tanpa login (data hasil game publik) dan tanpa teks
    // saldo/modal (baru v2.5.3).
    $info = api('GET', '/user/info');
    if ($lastHttp === 401 || !infoAkunValid($info)) {
        tokenMati(); // coba login ulang pakai email + sandi; kalau gagal dia berhenti sendiri
        $info = api('GET', '/user/info'); // coba lagi dengan token baru
    }
    if ($info === null || !infoAkunValid($info)) {
        echo "Tidak bisa mengambil info akun (token tidak valid dan login ulang gagal), berhenti.\n";
        exit(1);
    }
    $nick = $info['nickName'] ?? $info['data']['nickName'] ?? '?';
    // Saldo utama bot adalah diamond; gold menutupi kekurangan saat
    // taruhan (server mengambil diamond dulu — sama seperti web).
    $saldo = (float)($info['diamond'] ?? $info['data']['diamond'] ?? 0);
    $saldoGold = (float)($info['gold'] ?? $info['data']['gold'] ?? 0);
    echo "Login sebagai: $nick | Diamond: $saldo | Gold: $saldoGold\n";
    if (saldoTersedia() < $nominal) {
        echo "Diamond ($saldo) + Gold ($saldoGold) = " . saldoTersedia() . " lebih kecil dari nominal ($nominal). Bot berhenti sebelum taruhan.\n";
        echo "Isi saldo dulu kalau mau bertaruh, atau kecilkan nominal di menu.\n";
        echo "Atau pilih mode 1 (prediksi saja) di menu untuk menguji prediksi tanpa bertaruh.\n";
        exit(0);
    }
    // Modal awal = saldo saat bot mulai (dipakai menghitung +/- dan target).
    $modalAwal = saldoTersedia();
    echo "Modal awal: " . number_format($modalAwal, 2, '.', '') . " (Diamond: $saldo | Gold: $saldoGold)" . "\n";
}
if ($targetProfit > 0) {
    echo "Target profit: $targetProfit $satuan (bot berhenti kalau tercapai)\n";
}
if ($batasSaldoBawah > 0) {
    echo "Berhenti jika saldo di bawah: $batasSaldoBawah $satuan (bot berhenti sebelum taruhan)\n";
}
if ($autoParlayBatas > 0) {
    echo "Auto Parlay: AKTIF (taruhan naik x" . sprintf('%g', $martingaleMult) . " tiap menang, batas $autoParlayBatas menang beruntun)\n";
}
if ($followWlAktif || $reverseWlAktif) {
    echo "Fitur pola WL: " . trim(($followWlAktif ? 'Auto Follow WL ' : '') . ($reverseWlAktif ? 'Auto Reverse' : '')) . " AKTIF\n";
}

// Daftar warna X50 dari server (id + odds). Kalau gagal, pakai
// daftar dari tangkapan 9 Des 2026 sebagai cadangan.
$warnaTaruhan = [
    'blue' => ['id' => 2857, 'odds' => 2.0],
    'red' => ['id' => 2856, 'odds' => 3.0],
    'green' => ['id' => 2855, 'odds' => 5.0],
    'gold' => ['id' => 2854, 'odds' => 50.0],
];
$faceOdds = [];
$dtOdds = ['0' => 2.0, '1' => 2.0, '2' => 9.0];
// Daftar taruhan HiLo dari server (id + odds + nama asli). Kalau
// gagal, pakai odds dari aturan main di situs sebagai cadangan —
// tapi taruhan BUTUH id dari stuff, jadi tanpa id bot tidak bisa bet.
$hiloTaruhan = [
    'red' => ['id' => 0, 'odds' => 2.0, 'nama' => 'RED'],
    'black' => ['id' => 0, 'odds' => 2.0, 'nama' => 'BLACK'],
    'face' => ['id' => 0, 'odds' => 3.0, 'nama' => 'J,Q,K,A'],
];
if ($game === 'x50') {
    $stuff = api('GET', '/multi/roulette/129/stuff');
    $daftarStuff = null;
    if (is_array($stuff)) {
        $daftarStuff = $stuff;
        if (isset($stuff['data']) && is_array($stuff['data'])) $daftarStuff = $stuff['data'];
    }
    if (is_array($daftarStuff)) {
        $ketemu = 0;
        foreach ($daftarStuff as $s) {
            if (!is_array($s) || (int)($s['betType'] ?? 1) !== 0) continue;
            $w = strtolower((string)($s['stuffName'] ?? ''));
            if (!isset($warnaTaruhan[$w])) continue;
            $warnaTaruhan[$w] = ['id' => (int)$s['id'], 'odds' => (float)$s['odds']];
            $ketemu++;
        }
        if ($ketemu > 0) {
            $daftar = [];
            foreach ($warnaTaruhan as $w => $v) $daftar[] = "$w {$v['odds']}x";
            echo "Pilihan warna dari server: " . implode(', ', $daftar) . "\n";
        }
    }
} elseif ($game === 'dice') {
    $stuff = api('GET', '/multi/dice/130/stuff');
    $daftarStuff = null;
    if (is_array($stuff)) {
        $daftarStuff = $stuff;
        if (isset($stuff['data']) && is_array($stuff['data'])) $daftarStuff = $stuff['data'];
    }
    if (is_array($daftarStuff)) {
        foreach ($daftarStuff as $s) {
            if (!is_array($s) || (int)($s['betType'] ?? 1) !== 0) continue;
            $fs = mukaHasil((string)($s['stuffName'] ?? ''));
            $f = $fs[0] ?? '';
            if ($f === '') continue;
            $faceOdds[$f] = (float)$s['odds'];
        }
        if (count($faceOdds) > 0) {
            $daftar = [];
            foreach (['1', '2', '3', '4', '5', '6'] as $f) {
                if (isset($faceOdds[$f])) $daftar[] = "$f {$faceOdds[$f]}x";
            }
            if (count($daftar) > 0) echo "Pilihan angka dari server: " . implode(', ', $daftar) . "\n";
        }
    }
} elseif ($game === 'dt') {
    // Daftar taruhan Dragon Tiger dari server (odds). Kalau gagal,
    // pakai 2x/2x/9x (dari aturan main di situs). Taruhan tidak
    // butuh stuff karena memakai betSymbol ("bet0"/"bet1"/"bet2").
    $stuff = api('GET', '/multi/td/134/stuff');
    $daftarStuff = null;
    if (is_array($stuff)) {
        $daftarStuff = $stuff;
        if (isset($stuff['data']) && is_array($stuff['data'])) $daftarStuff = $stuff['data'];
    }
    if (is_array($daftarStuff)) {
        foreach ($daftarStuff as $s) {
            if (!is_array($s)) continue;
            $nm = strtolower((string)($s['stuffName'] ?? $s['betSymbol'] ?? ''));
            $kunci = '';
            if (strpos($nm, 'dragon') !== false || $nm === 'bet0') $kunci = '0';
            elseif (strpos($nm, 'tiger') !== false || $nm === 'bet1') $kunci = '1';
            elseif (strpos($nm, 'tie') !== false || $nm === 'bet2') $kunci = '2';
            if ($kunci === '') continue;
            $dtOdds[$kunci] = (float)($s['odds'] ?? $dtOdds[$kunci]);
        }
    }
    $daftar = [];
    foreach (['0' => 'DRAGON', '1' => 'TIGER', '2' => 'TIE'] as $k => $nm) $daftar[] = "$nm {$dtOdds[$k]}x";
    echo "Pilihan taruhan dari server: " . implode(', ', $daftar) . "\n";
} elseif ($game === 'hilo') {
    $stuff = api('GET', '/multi/roulette/127/stuff');
    $daftarStuff = null;
    if (is_array($stuff)) {
        $daftarStuff = $stuff;
        if (isset($stuff['data']) && is_array($stuff['data'])) $daftarStuff = $stuff['data'];
    }
    if (is_array($daftarStuff)) {
        foreach ($daftarStuff as $s) {
            if (!is_array($s)) continue;
            $nm = strtolower(str_replace(' ', '', (string)($s['stuffName'] ?? $s['betSymbol'] ?? '')));
            $kunci = '';
            if ($nm === 'red') $kunci = 'red';
            elseif ($nm === 'black') $kunci = 'black';
            elseif ($nm === 'j,q,k,a' || $nm === 'jqka') $kunci = 'face';
            if ($kunci === '') continue;
            $hiloTaruhan[$kunci] = [
                'id' => (int)$s['id'],
                'odds' => (float)($s['odds'] ?? $hiloTaruhan[$kunci]['odds']),
                'nama' => (string)($s['stuffName'] ?? $hiloTaruhan[$kunci]['nama']),
            ];
        }
    }
    $daftar = [];
    foreach (['red' => 'RED', 'black' => 'BLACK', 'face' => 'J,Q,K,A'] as $k => $nm) {
        $daftar[] = "$nm {$hiloTaruhan[$k]['odds']}x";
    }
    echo "Pilihan taruhan dari server: " . implode(', ', $daftar) . "\n";
    if ($mode === 'auto_bet') {
        // Taruhan butuh id dari stuff; kalau tidak ketemu, berhenti
        // supaya tidak bertaruh buta. Kirim daftar stuff ke Muse.
        $kurang = [];
        foreach (['red', 'black', 'face'] as $k) {
            if ($hiloTaruhan[$k]['id'] <= 0) $kurang[] = $k;
        }
        if (count($kurang) > 0) {
            echo "ID taruhan HiLo tidak ditemukan di server (" . implode(', ', $kurang) . "). Bot berhenti — kirim daftar stuff ke Muse.\n";
            exit(1);
        }
    }
}
echo ($mode === 'predict_only' ? "Mode prediksi saja (tanpa login). Bot mulai... (Ctrl+C untuk berhenti)\n\n" : "Saldo cukup. Bot mulai... (Ctrl+C untuk berhenti)\n\n");
echo "Strategi: $strategy | Mode: $mode\n";
if ($mode === 'predict_only') echo "Mode predict_only: hanya prediksi, TIDAK bertaruh.\n";
echo "\n";

// ---------- LOOP WINGO ----------
// Format tampilan per periode:
//   PERIODE : 202612085674
//   PREDIKSI: SMALL
//
//   00:12   (timer hitung mundur saja, update tiap detik)
//   RESULT  : 7B  LOSS
//
//   [ W:0 | L:1 | Total:1 | WR:0.0% | WS:0/0 | LS:1/1 ]
// WS = streak menang berjalan / terbanyak, LS = streak kalah
// berjalan / terbanyak.
function jalankanWingo(): void
{
    global $mode, $strategy, $nominal, $martingale, $martingaleMax, $martingaleMult, $type, $lastHttp, $saldo, $saldoGold, $minBet, $pasarWingo;
    $skorBenar = 0;
    $skorTotal = 0;
    $winStreak = 0;
    $loseStreak = 0;
    $maxWinStreak = 0;
    $maxLoseStreak = 0;
    $lastPeriod = '';

    while (true) {
        $round = api('GET', "/lottery/curRound?type=$type");
        if ($round === null || !isset($round['period'])) {
            if ($lastHttp === 401 || tokenBermasalah($round)) tokenMati();
            echo "curRound gagal, coba lagi 5 detik...\n";
            sleep(5);
            continue;
        }
        $period = (string)$round['period'];
        $roundId = (int)($round['id'] ?? 0);
        // Jangan proses periode yang sama dua kali: kalau server masih
        // mengembalikan periode yang baru saja selesai, tunggu sampai
        // periode berikutnya muncul.
        if ($period === $lastPeriod) {
            sleep(2);
            continue;
        }
        // endTime dalam milidetik -> detik.
        $endTs = isset($round['endTime']) ? (int)((int)$round['endTime'] / 1000) : false;

        // 1. PREDIKSI dari riwayat hasil terakhir (RED/GREEN/BIG/SMALL).
        $pilih = $pasarWingo === 'ukuran' ? ['big', 'small'][mt_rand(0, 1)] : ($pasarWingo === 'combo' ? ['sr', 'sg', 'br', 'bg'][mt_rand(0, 3)] : ($pasarWingo === 'angka' ? (string)mt_rand(0, 9) : ['red', 'green', 'big', 'small'][mt_rand(0, 3)]));
        $hist = api('GET', "/lottery/rounds?page=1&count=20&type=$type");
        if (tokenBermasalah($hist)) {
            tokenMati();
            $hist = api('GET', "/lottery/rounds?page=1&count=20&type=$type");
        }
        if ($hist !== null && isset($hist['items']) && is_array($hist['items'])) {
            $pilih = prediksiWingo($hist['items'], $strategy, $pasarWingo);
        }
        [$pilihTampil, $pilihBet, $catatanWl] = terapkanPolaWl('wingo', $pilih);
        $namaWingo = ['sr' => 'S/R', 'sg' => 'S/G', 'br' => 'B/R', 'bg' => 'B/G'];
        $predEn = ctype_digit($pilihTampil) ? 'ANGKA ' . $pilihTampil . ' (9x)' : ($namaWingo[$pilihTampil] ?? strtoupper($pilihTampil));
        $predBetEn = ctype_digit($pilihBet) ? 'ANGKA ' . $pilihBet : ($namaWingo[$pilihBet] ?? strtoupper($pilihBet));
        gambarUlangHeader(); // gambar ulang logo kalau layar berubah ukuran
        echo "\033[1;33mPERIODE \033[0m: \033[1;37m$period\033[0m\n";
        echo "\033[1;32mPREDIKSI\033[0m: \033[1;36m$predEn\033[0m\n";
        if ($catatanWl !== '') echo "$catatanWl\n";
        echo "\n";

        $betStatus = '';
        if ($mode === 'predict_only') {
            echo "(predict_only)\n";
        } else {
            // 2. AUTO BET sesuai prediksi.
            // Martingale: taruhan = nominal x pengali^(kalah beruntun),
            // dibatasi martingaleMax level, setelah itu balik ke nominal awal.
            $taruhan = taruhanBerikut($loseStreak);
            // Saldo dicek ulang tiap periode karena taruhan bisa membesar.
            // Server mengambil diamond dulu, kekurangannya dari gold
            // (sama seperti web) — jadi yang dicek diamond + gold.
            $infoBaru = api('GET', '/user/info');
            if ($lastHttp === 401 || ($infoBaru !== null && !infoAkunValid($infoBaru))) {
                tokenMati();
                $infoBaru = api('GET', '/user/info');
            }
            if ($infoBaru !== null) {
                $saldo = (float)($infoBaru['diamond'] ?? $infoBaru['data']['diamond'] ?? $saldo);
                $saldoGold = (float)($infoBaru['gold'] ?? $infoBaru['data']['gold'] ?? $saldoGold);
            }
            if (saldoDiBawahBatas()) break; // stop-loss: saldo di bawah batas user
            if (saldoTersedia() < $taruhan) {
                echo "\033[1;31mDiamond ($saldo) + Gold ($saldoGold) = " . saldoTersedia() . " lebih kecil dari taruhan ($taruhan). Bot berhenti.\033[0m\n";
                break;
            }
            echo "\033[1;36mTARUHAN \033[0m: \033[1;33m$taruhan\033[0m koin" . ($pilihBet !== $pilihTampil ? " ($predBetEn)" : "") . "\n";
            $betStatus = kirimTaruhan('wingo', $roundId, $period, $pilihBet, $taruhan);
            tampilSaldoTarget(); // SALDO di samping TARUHAN
        }

        // Timer hitung mundur saja (tanpa teks) + tunggu hasil.
        // Hasil dicari di rounds: item dengan period sama dan status 1.
        $hasil = null;
        for ($i = 0; $i < 60; $i++) {
            $sisa = ($endTs !== false) ? $endTs - time() : null;
            if ($sisa !== null && $sisa > 0) {
                echo "\r" . sprintf('%02d:%02d', (int)($sisa / 60), $sisa % 60) . '   ';
            } else {
                echo "\r00:00   ";
            }
            if (function_exists('flush')) flush();
            sleep(1);
            $list = api('GET', "/lottery/rounds?page=1&count=20&type=$type");
            if ($list === null) {
                if ($lastHttp === 401) tokenMati();
                continue;
            }
            if (tokenBermasalah($list)) {
                tokenMati();
                continue;
            }
            if (!isset($list['items']) || !is_array($list['items'])) continue;
            foreach ($list['items'] as $item) {
                if ((string)($item['period'] ?? '') === $period && (int)($item['status'] ?? 0) === 1 && isset($item['number'])) {
                    $hasil = $item;
                    break 2;
                }
            }
        }
        echo "\n";
        if ($hasil === null) {
            echo "Hasil $period belum muncul setelah 60 detik, lanjut.\n";
            $lastPeriod = $period;
            continue;
        }
        $angka = (int)$hasil['number'];
        $huruf = $angka >= 5 ? 'B' : 'S';
        $nilai = nilaiWingo($pilihBet, $angka); // 'win' | 'loss' | 'skip'

        // Nilai prediksi: WINN / LOSS / SKIP + statistik W/L/Total/WR/WS/LS.
        // WS/LS menampilkan rekor beruntun TERBANYAK (tidak di-reset).
        // SKIP = taruhan warna kena angka ungu (GREEN hasil 5 /
        // RED hasil 0): profit setengah tetap masuk saldo, tapi
        // ronde tidak dihitung W/L — riwayat WL, streak, dan
        // taruhan ronde berikutnya tetap sama seperti ronde ini.
        if ($nilai === 'skip') {
            $winlose = 'SKIP';
        } else {
            catatWl($nilai === 'win', $loseStreak); // riwayat W/L + siklus Auto Parlay
            $skorTotal++;
            if ($nilai === 'win') {
                $skorBenar++;
                $winStreak++;
                $loseStreak = 0;
                if ($winStreak > $maxWinStreak) $maxWinStreak = $winStreak;
                $winlose = 'WINN';
            } else {
                $winStreak = 0;
                $loseStreak++;
                if ($loseStreak > $maxLoseStreak) $maxLoseStreak = $loseStreak;
                $winlose = 'LOSS';
            }
        }
        $kalah = $skorTotal - $skorBenar;
        $wr = $skorTotal > 0 ? ($skorBenar / $skorTotal * 100) : 0;
        $bgBola = warnaBola($angka);
        $bgHasil = $winlose === 'WINN' ? "\033[42m" : ($winlose === 'SKIP' ? "\033[45m" : "\033[41m");
        echo "\033[1;37mRESULT  \033[0m: {$bgBola} {$angka}{$huruf} \033[0m  {$bgHasil} $winlose \033[0m" . ($winlose === 'SKIP' ? " (ungu, profit setengah)" : "") . "\n";
        echo "\n";
        echo "[ \033[32mW:$skorBenar\033[0m | \033[31mL:$kalah\033[0m | Total:$skorTotal | WR:" . ($wr >= 50 ? "\033[32m" : "\033[31m") . number_format($wr, 1) . "%\033[0m | WS:$winStreak/$maxWinStreak | LS:$loseStreak/$maxLoseStreak ]\n";

        if ($betStatus === 'terkirim') {
            // Ambil riwayat taruhan saya untuk menampilkan hasil taruhan.
            $mine = api('GET', '/lottery/total/bet?page=1&count=10');
            if ($mine !== null && isset($mine['items']) && is_array($mine['items'])) {
                foreach ($mine['items'] as $o) {
                    if ((string)($o['period'] ?? '') !== $period) continue;
                    $win = (float)($o['betWinAmount'] ?? 0);
                    $ket = $winlose === 'SKIP' ? 'SKIP' : ($win > 0 ? 'MENANG' : 'KALAH');
                    echo "Taruhan: $ket, menang: $win koin\n";
                    break;
                }
            }
            // Saldo terbaru setelah periode ini (diamond + gold).
            $info2 = api('GET', '/user/info');
            if ($info2 !== null) {
                $saldo2 = (float)($info2['diamond'] ?? $info2['data']['diamond'] ?? $saldo);
                $saldoGold2 = (float)($info2['gold'] ?? $info2['data']['gold'] ?? $saldoGold);
                echo "Diamond: " . number_format($saldo2, 2, '.', '') . " | Gold: " . number_format($saldoGold2, 2, '.', '') . "\n";
                $saldo = $saldo2;
                $saldoGold = $saldoGold2;
            }
        }
        $capaiTarget = tampilSaldoTarget($mode === 'predict_only'); // auto_bet: SALDO sudah di TARUHAN
        echo "\n";
        $lastPeriod = $period;
        if ($capaiTarget) break;
    }
}

// ---------- LOOP X50 ----------
// Format tampilan per periode:
//   PERIODE : 202612085674
//   PREDIKSI: BLUE (2x)
//
//   00:12   (timer hitung mundur saja, update tiap detik)
//   RESULT  : blue-7  WINN
//
//   [ W:0 | L:1 | Total:1 | WR:0.0% | WS:0/0 | LS:1/1 ]
function jalankanX50(): void
{
    global $mode, $strategy, $nominal, $martingale, $martingaleMax, $martingaleMult, $lastHttp, $saldo, $saldoGold, $warnaTaruhan, $minBet;
    $skorBenar = 0;
    $skorTotal = 0;
    $winStreak = 0;
    $loseStreak = 0;
    $maxWinStreak = 0;
    $maxLoseStreak = 0;
    $lastPeriod = '';
    // Arah daftar stuffNames di /total: 'baru-dulu' (terbaru di depan)
    // atau 'lama-dulu' (terbaru di belakang). Asumsi awal terbaru dulu;
    // dikoreksi otomatis saat hasil baru pertama kali terdeteksi.
    $urutanTotal = 'baru-dulu';

    while (true) {
        $round = api('GET', '/multi/roulette/129/curRound');
        if ($round === null || !isset($round['period'])) {
            if ($lastHttp === 401 || tokenBermasalah($round)) tokenMati();
            echo "curRound gagal, coba lagi 5 detik...\n";
            sleep(5);
            continue;
        }
        $period = (string)$round['period'];
        $roundId = (int)($round['id'] ?? 0);
        // Jangan proses periode yang sama dua kali: kalau server masih
        // mengembalikan periode yang baru saja selesai, tunggu sampai
        // periode berikutnya muncul.
        if ($period === $lastPeriod) {
            sleep(2);
            continue;
        }
        // endTime dalam milidetik -> detik.
        $endTs = isset($round['endTime']) ? (int)((int)$round['endTime'] / 1000) : false;

        // 1. PREDIKSI dari riwayat hasil terakhir (GET /total,
        // 200 hasil). Ambil 20 terbaru untuk prediksi. Urutan daftar
        // dideteksi saat hasil baru muncul (lihat bawah); sebelum
        // terdeteksi, diasumsikan terbaru dulu.
        $warnaAcak = ['blue', 'red', 'green', 'gold'];
        $pilih = $warnaAcak[mt_rand(0, 3)];
        $histTotal = api('GET', '/multi/roulette/129/total');
        if (tokenBermasalah($histTotal)) {
            tokenMati();
            $histTotal = api('GET', '/multi/roulette/129/total');
        }
        $namaRiwayat = [];
        if ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) {
            $namaRiwayat = $histTotal['stuffNames'];
            if ($urutanTotal === 'lama-dulu') $namaRiwayat = array_reverse($namaRiwayat);
            $namaRiwayat = array_slice($namaRiwayat, 0, 20);
        }
        if (count($namaRiwayat) > 0) {
            $itemsRiwayat = [];
            foreach ($namaRiwayat as $nm) $itemsRiwayat[] = ['resultBoxStuffName' => $nm];
            $pilih = prediksiX50($itemsRiwayat, $strategy);
        }
        // Simpan daftar total saat ronde ini dimulai, untuk mendeteksi
        // hasil baru nanti (daftar bergeser satu saat ronde selesai).
        $totalAwal = ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) ? $histTotal['stuffNames'] : null;
        $predEn = strtoupper($pilih);
        $oddsPilih = $warnaTaruhan[$pilih]['odds'] ?? 0;
        gambarUlangHeader(); // gambar ulang logo kalau layar berubah ukuran
        echo "\033[1;33mPERIODE \033[0m: \033[1;37m$period\033[0m\n";
        echo "\033[1;32mPREDIKSI\033[0m: \033[1;36m$predEn ({$oddsPilih}x)\033[0m\n";
        echo "\n";

        $betStatus = '';
        if ($mode === 'predict_only') {
            echo "(predict_only)\n";
        } else {
            // 2. AUTO BET sesuai prediksi.
            // Martingale: taruhan = nominal x pengali^(kalah beruntun),
            // dibatasi martingaleMax level, setelah itu balik ke nominal awal.
            $taruhan = taruhanBerikut($loseStreak);
            // Saldo dicek ulang tiap periode karena taruhan bisa membesar.
            // X50 memakai diamond + gold (server mengambil diamond dulu,
            // kekurangannya dari gold — sama seperti web).
            $infoBaru = api('GET', '/user/info');
            if ($lastHttp === 401 || ($infoBaru !== null && !infoAkunValid($infoBaru))) {
                tokenMati();
                $infoBaru = api('GET', '/user/info');
            }
            if ($infoBaru !== null) {
                $saldo = (float)($infoBaru['diamond'] ?? $infoBaru['data']['diamond'] ?? $saldo);
                $saldoGold = (float)($infoBaru['gold'] ?? $infoBaru['data']['gold'] ?? $saldoGold);
            }
            if (saldoDiBawahBatas()) break; // stop-loss: saldo di bawah batas user
            if (saldoTersedia() < $taruhan) {
                echo "\033[1;31mDiamond ($saldo) + Gold ($saldoGold) = " . saldoTersedia() . " lebih kecil dari taruhan ($taruhan). Bot berhenti.\033[0m\n";
                break;
            }
            echo "\033[1;36mTARUHAN \033[0m: \033[1;33m$taruhan\033[0m diamond ($predEn {$oddsPilih}x)\n";
            $betStatus = kirimTaruhan('x50', $roundId, $period, $pilih, $taruhan);
            tampilSaldoTarget(); // SALDO di samping TARUHAN
        }

        // Timer hitung mundur saja (tanpa teks) + tunggu hasil.
        // Hasil dicari di /total: daftar stuffNames bergeser satu saat
        // ronde selesai (hasil baru masuk di satu ujung, yang paling
        // lama keluar di ujung lain). Hasil baru HANYA dicari setelah
        // timer habis, supaya hasil ronde sebelumnya yang telat muncul
        // tidak dikira hasil ronde ini.
        $hasil = null;
        for ($i = 0; $i < 60; $i++) {
            $sisa = ($endTs !== false) ? $endTs - time() : null;
            if ($sisa !== null && $sisa > 0) {
                echo "\r" . sprintf('%02d:%02d', (int)($sisa / 60), $sisa % 60) . '   ';
            } else {
                echo "\r00:00   ";
            }
            if (function_exists('flush')) flush();
            sleep(1);
            if ($sisa !== null && $sisa > 0) continue;
            $tot = api('GET', '/multi/roulette/129/total');
            if ($tot === null) {
                if ($lastHttp === 401) tokenMati();
                continue;
            }
            if (tokenBermasalah($tot)) {
                tokenMati();
                continue;
            }
            if (!isset($tot['stuffNames']) || !is_array($tot['stuffNames'])) continue;
            $baru = $tot['stuffNames'];
            if (!is_array($totalAwal) || count($baru) === 0) continue;
            if ($baru === $totalAwal) continue; // belum ada hasil baru
            // Tentukan hasil baru + arah daftar dari pergeserannya.
            $n = count($baru);
            $m = count($totalAwal);
            if ($n >= 2 && $m >= 2 && $baru[1] === $totalAwal[0]) {
                // Terbaru dulu: hasil baru di depan.
                $urutanTotal = 'baru-dulu';
                $namaHasil = (string)$baru[0];
            } elseif ($n >= 2 && $m >= 2 && $baru[0] === $totalAwal[1]) {
                // Terlama dulu: hasil baru di belakang.
                $urutanTotal = 'lama-dulu';
                $namaHasil = (string)$baru[$n - 1];
            } elseif ($urutanTotal === 'lama-dulu') {
                $namaHasil = (string)$baru[$n - 1];
            } else {
                $namaHasil = (string)$baru[0];
            }
            $hasil = ['resultBoxStuffName' => $namaHasil];
            $totalAwal = $baru;
            break;
        }
        echo "\n";
        if ($hasil === null) {
            echo "Hasil $period belum muncul setelah 60 detik, lanjut.\n";
            $lastPeriod = $period;
            continue;
        }
        $namaHasil = (string)($hasil['resultBoxStuffName'] ?? $hasil['betNumber'] ?? '');
        $aktual = warnaHasil($namaHasil);
        if ($aktual === '') {
            echo "Hasil $period: $namaHasil (tidak dikenal), lanjut tanpa skor.\n";
            $lastPeriod = $period;
            continue;
        }

        // Nilai prediksi: WINN / LOSS + statistik W/L/Total/WR/WS/LS.
        // WS/LS menampilkan rekor beruntun TERBANYAK (tidak di-reset).
        catatWl($aktual === $pilih, $loseStreak); // riwayat W/L + siklus Auto Parlay
        $skorTotal++;
        if ($aktual === $pilih) {
            $skorBenar++;
            $winStreak++;
            $loseStreak = 0;
            if ($winStreak > $maxWinStreak) $maxWinStreak = $winStreak;
            $winlose = 'WINN';
        } else {
            $winStreak = 0;
            $loseStreak++;
            if ($loseStreak > $maxLoseStreak) $maxLoseStreak = $loseStreak;
            $winlose = 'LOSS';
        }
        $kalah = $skorTotal - $skorBenar;
        $wr = $skorTotal > 0 ? ($skorBenar / $skorTotal * 100) : 0;
        $bgHasilWarna = warnaLatar($aktual);
        $bgHasil = $winlose === 'WINN' ? "\033[42m" : "\033[41m";
        echo "\033[1;37mRESULT  \033[0m: {$bgHasilWarna} $namaHasil \033[0m  {$bgHasil} $winlose \033[0m\n";
        echo "\n";
        echo "[ \033[32mW:$skorBenar\033[0m | \033[31mL:$kalah\033[0m | Total:$skorTotal | WR:" . ($wr >= 50 ? "\033[32m" : "\033[31m") . number_format($wr, 1) . "%\033[0m | WS:$winStreak/$maxWinStreak | LS:$loseStreak/$maxLoseStreak ]\n";

        if ($betStatus === 'terkirim') {
            // Ambil riwayat taruhan saya untuk menampilkan hasil taruhan.
            $mine = api('GET', '/multi/x50/129/order?page=1&count=10');
            if ($mine !== null && isset($mine['items']) && is_array($mine['items'])) {
                foreach ($mine['items'] as $o) {
                    if ((string)($o['period'] ?? '') !== $period) continue;
                    $win = (float)($o['betWinAmount'] ?? 0);
                    $ket = $win > 0 ? 'MENANG' : 'KALAH';
                    echo "Taruhan: $ket, menang: $win diamond\n";
                    break;
                }
            }
            // Saldo terbaru setelah periode ini.
            $info2 = api('GET', '/user/info');
            if ($info2 !== null) {
                $saldo2 = (float)($info2['diamond'] ?? $info2['data']['diamond'] ?? $saldo);
                $saldoGold2 = (float)($info2['gold'] ?? $info2['data']['gold'] ?? $saldoGold);
                echo "Diamond: " . number_format($saldo2, 2, '.', '') . " | Gold: " . number_format($saldoGold2, 2, '.', '') . "\n";
                $saldo = $saldo2;
                $saldoGold = $saldoGold2;
            }
        }
        $capaiTarget = tampilSaldoTarget($mode === 'predict_only'); // auto_bet: SALDO sudah di TARUHAN
        echo "\n";
        $lastPeriod = $period;
        if ($capaiTarget) break;
    }
}

// ---------- LOOP DICE ----------
// Format tampilan per periode:
//   PERIODE : 202612085674
//   PREDIKSI: 6
//
//   00:12   (timer hitung mundur saja, update tiap detik)
//   RESULT  : 6,5,2  WINN
//
//   [ W:0 | L:1 | Total:1 | WR:0.0% | WS:0/0 | LS:1/1 ]
function jalankanDice(): void
{
    global $mode, $strategy, $nominal, $martingale, $martingaleMax, $martingaleMult, $lastHttp, $saldo, $saldoGold, $faceOdds, $minBet;
    $skorBenar = 0;
    $skorTotal = 0;
    $winStreak = 0;
    $loseStreak = 0;
    $maxWinStreak = 0;
    $maxLoseStreak = 0;
    $lastPeriod = '';
    // Arah daftar stuffNames di /total: 'baru-dulu' (terbaru di depan)
    // atau 'lama-dulu' (terbaru di belakang). Asumsi awal terbaru dulu;
    // dikoreksi otomatis saat hasil baru pertama kali terdeteksi.
    $urutanTotal = 'baru-dulu';

    while (true) {
        $round = api('GET', '/multi/dice/130/curRound');
        if ($round === null || !isset($round['period'])) {
            if ($lastHttp === 401 || tokenBermasalah($round)) tokenMati();
            echo "curRound gagal, coba lagi 5 detik...\n";
            sleep(5);
            continue;
        }
        $period = (string)$round['period'];
        $roundId = (int)($round['id'] ?? 0);
        // Jangan proses periode yang sama dua kali: kalau server masih
        // mengembalikan periode yang baru saja selesai, tunggu sampai
        // periode berikutnya muncul.
        if ($period === $lastPeriod) {
            sleep(2);
            continue;
        }
        // endTime dalam milidetik -> detik.
        $endTs = isset($round['endTime']) ? (int)((int)$round['endTime'] / 1000) : false;

        // 1. PREDIKSI dari riwayat hasil terakhir (GET /total,
        // 200 hasil). Ambil 20 terbaru untuk prediksi. Urutan daftar
        // dideteksi saat hasil baru muncul (lihat bawah); sebelum
        // terdeteksi, diasumsikan terbaru dulu.
        $mukaAcak = ['1', '2', '3', '4', '5', '6'];
        $pilih = $mukaAcak[mt_rand(0, 5)];
        $histTotal = api('GET', '/multi/dice/130/total');
        if (tokenBermasalah($histTotal)) {
            tokenMati();
            $histTotal = api('GET', '/multi/dice/130/total');
        }
        $namaRiwayat = [];
        if ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) {
            $namaRiwayat = $histTotal['stuffNames'];
            if ($urutanTotal === 'lama-dulu') $namaRiwayat = array_reverse($namaRiwayat);
            $namaRiwayat = array_slice($namaRiwayat, 0, 20);
        }
        if (count($namaRiwayat) > 0) {
            $itemsRiwayat = [];
            foreach ($namaRiwayat as $nm) $itemsRiwayat[] = ['resultBoxStuffName' => $nm];
            $pilih = prediksiDice($itemsRiwayat, $strategy);
        }
        // Simpan daftar total saat ronde ini dimulai, untuk mendeteksi
        // hasil baru nanti (daftar bergeser satu saat ronde selesai).
        $totalAwal = ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) ? $histTotal['stuffNames'] : null;
        $predEn = $pilih;
        $oddsPilih = $faceOdds[$pilih] ?? null;
        $teksOdds = $oddsPilih !== null ? " ({$oddsPilih}x)" : "";
        gambarUlangHeader(); // gambar ulang logo kalau layar berubah ukuran
        echo "\033[1;33mPERIODE \033[0m: \033[1;37m$period\033[0m\n";
        echo "\033[1;32mPREDIKSI\033[0m: \033[1;36m$predEn$teksOdds\033[0m\n";
        echo "\n";

        $betStatus = '';
        if ($mode === 'predict_only') {
            echo "(predict_only)\n";
        } else {
            // 2. AUTO BET sesuai prediksi.
            // Martingale: taruhan = nominal x pengali^(kalah beruntun),
            // dibatasi martingaleMax level, setelah itu balik ke nominal awal.
            $taruhan = taruhanBerikut($loseStreak);
            // Saldo dicek ulang tiap periode karena taruhan bisa membesar.
            // Dice memakai diamond + gold (server mengambil diamond dulu,
            // kekurangannya dari gold — sama seperti web).
            $infoBaru = api('GET', '/user/info');
            if ($lastHttp === 401 || ($infoBaru !== null && !infoAkunValid($infoBaru))) {
                tokenMati();
                $infoBaru = api('GET', '/user/info');
            }
            if ($infoBaru !== null) {
                $saldo = (float)($infoBaru['diamond'] ?? $infoBaru['data']['diamond'] ?? $saldo);
                $saldoGold = (float)($infoBaru['gold'] ?? $infoBaru['data']['gold'] ?? $saldoGold);
            }
            if (saldoDiBawahBatas()) break; // stop-loss: saldo di bawah batas user
            if (saldoTersedia() < $taruhan) {
                echo "\033[1;31mDiamond ($saldo) + Gold ($saldoGold) = " . saldoTersedia() . " lebih kecil dari taruhan ($taruhan). Bot berhenti.\033[0m\n";
                break;
            }
            echo "\033[1;36mTARUHAN \033[0m: \033[1;33m$taruhan\033[0m diamond (angka $predEn$teksOdds)\n";
            $betStatus = kirimTaruhan('dice', $roundId, $period, $pilih, $taruhan);
            tampilSaldoTarget(); // SALDO di samping TARUHAN
        }

        // Timer hitung mundur saja (tanpa teks) + tunggu hasil.
        // Hasil dicari di /total: daftar stuffNames bergeser satu saat
        // ronde selesai (hasil baru masuk di satu ujung, yang paling
        // lama keluar di ujung lain). Hasil baru HANYA dicari setelah
        // timer habis, supaya hasil ronde sebelumnya yang telat muncul
        // tidak dikira hasil ronde ini.
        $hasil = null;
        for ($i = 0; $i < 60; $i++) {
            $sisa = ($endTs !== false) ? $endTs - time() : null;
            if ($sisa !== null && $sisa > 0) {
                echo "\r" . sprintf('%02d:%02d', (int)($sisa / 60), $sisa % 60) . '   ';
            } else {
                echo "\r00:00   ";
            }
            if (function_exists('flush')) flush();
            sleep(1);
            if ($sisa !== null && $sisa > 0) continue;
            $tot = api('GET', '/multi/dice/130/total');
            if ($tot === null) {
                if ($lastHttp === 401) tokenMati();
                continue;
            }
            if (tokenBermasalah($tot)) {
                tokenMati();
                continue;
            }
            if (!isset($tot['stuffNames']) || !is_array($tot['stuffNames'])) continue;
            $baru = $tot['stuffNames'];
            if (!is_array($totalAwal) || count($baru) === 0) continue;
            if ($baru === $totalAwal) continue; // belum ada hasil baru
            // Tentukan hasil baru + arah daftar dari pergeserannya.
            $n = count($baru);
            $m = count($totalAwal);
            if ($n >= 2 && $m >= 2 && $baru[1] === $totalAwal[0]) {
                // Terbaru dulu: hasil baru di depan.
                $urutanTotal = 'baru-dulu';
                $namaHasil = (string)$baru[0];
            } elseif ($n >= 2 && $m >= 2 && $baru[0] === $totalAwal[1]) {
                // Terlama dulu: hasil baru di belakang.
                $urutanTotal = 'lama-dulu';
                $namaHasil = (string)$baru[$n - 1];
            } elseif ($urutanTotal === 'lama-dulu') {
                $namaHasil = (string)$baru[$n - 1];
            } else {
                $namaHasil = (string)$baru[0];
            }
            $hasil = ['resultBoxStuffName' => $namaHasil];
            $totalAwal = $baru;
            break;
        }
        echo "\n";
        if ($hasil === null) {
            echo "Hasil $period belum muncul setelah 60 detik, lanjut.\n";
            $lastPeriod = $period;
            continue;
        }
        $namaHasil = (string)($hasil['resultBoxStuffName'] ?? $hasil['betNumber'] ?? '');
        // Hasil Dice = 3 dadu, misal "5,1,3". WINN kalau muka yang
        // diprediksi muncul di salah satu dari 3 dadu itu.
        $aktual = mukaHasil($namaHasil);
        if (count($aktual) === 0) {
            echo "Hasil $period: $namaHasil (tidak dikenal), lanjut tanpa skor.\n";
            $lastPeriod = $period;
            continue;
        }

        // Nilai prediksi: WINN / LOSS + statistik W/L/Total/WR/WS/LS.
        // WS/LS menampilkan rekor beruntun TERBANYAK (tidak di-reset).
        catatWl(in_array($pilih, $aktual, true), $loseStreak); // riwayat W/L + siklus Auto Parlay
        $skorTotal++;
        if (in_array($pilih, $aktual, true)) {
            $skorBenar++;
            $winStreak++;
            $loseStreak = 0;
            if ($winStreak > $maxWinStreak) $maxWinStreak = $winStreak;
            $winlose = 'WINN';
        } else {
            $winStreak = 0;
            $loseStreak++;
            if ($loseStreak > $maxLoseStreak) $maxLoseStreak = $loseStreak;
            $winlose = 'LOSS';
        }
        $kalah = $skorTotal - $skorBenar;
        $wr = $skorTotal > 0 ? ($skorBenar / $skorTotal * 100) : 0;
        $bgHasil = $winlose === 'WINN' ? "\033[42m" : "\033[41m";
        echo "\033[1;37mRESULT  \033[0m: $namaHasil  {$bgHasil} $winlose \033[0m\n";
        echo "\n";
        echo "[ \033[32mW:$skorBenar\033[0m | \033[31mL:$kalah\033[0m | Total:$skorTotal | WR:" . ($wr >= 50 ? "\033[32m" : "\033[31m") . number_format($wr, 1) . "%\033[0m | WS:$winStreak/$maxWinStreak | LS:$loseStreak/$maxLoseStreak ]\n";

        if ($betStatus === 'terkirim') {
            // Ambil riwayat taruhan saya untuk menampilkan hasil taruhan.
            $mine = api('GET', '/multi/dice/130/order?page=1&count=10');
            if ($mine !== null && isset($mine['items']) && is_array($mine['items'])) {
                foreach ($mine['items'] as $o) {
                    if ((string)($o['period'] ?? '') !== $period) continue;
                    $win = (float)($o['betWinAmount'] ?? 0);
                    $ket = $win > 0 ? 'MENANG' : 'KALAH';
                    echo "Taruhan: $ket, menang: $win diamond\n";
                    break;
                }
            }
            // Saldo terbaru setelah periode ini.
            $info2 = api('GET', '/user/info');
            if ($info2 !== null) {
                $saldo2 = (float)($info2['diamond'] ?? $info2['data']['diamond'] ?? $saldo);
                $saldoGold2 = (float)($info2['gold'] ?? $info2['data']['gold'] ?? $saldoGold);
                echo "Diamond: " . number_format($saldo2, 2, '.', '') . " | Gold: " . number_format($saldoGold2, 2, '.', '') . "\n";
                $saldo = $saldo2;
                $saldoGold = $saldoGold2;
            }
        }
        $capaiTarget = tampilSaldoTarget($mode === 'predict_only'); // auto_bet: SALDO sudah di TARUHAN
        echo "\n";
        $lastPeriod = $period;
        if ($capaiTarget) break;
    }
}

// ---------- LOOP DRAGON TIGER ----------
// Format tampilan per periode:
//   PERIODE : 202612085674
//   PREDIKSI: DRAGON (2x)
//
//   00:12   (timer hitung mundur saja, update tiap detik)
//   RESULT  : K-A (DRAGON)  WINN
//
//   [ W:0 | L:1 | Total:1 | WR:0.0% | WS:0/0 | LS:1/1 ]
function jalankanDt(): void
{
    global $mode, $strategy, $nominal, $martingale, $martingaleMax, $martingaleMult, $lastHttp, $saldo, $saldoGold, $dtOdds, $minBet;
    $skorBenar = 0;
    $skorTotal = 0;
    $winStreak = 0;
    $loseStreak = 0;
    $maxWinStreak = 0;
    $maxLoseStreak = 0;
    $lastPeriod = '';
    // Arah daftar stuffNames di /total: 'baru-dulu' (terbaru di depan)
    // atau 'lama-dulu' (terbaru di belakang). Asumsi awal terbaru dulu;
    // dikoreksi otomatis saat hasil baru pertama kali terdeteksi.
    $urutanTotal = 'baru-dulu';

    while (true) {
        $round = api('GET', '/multi/td/134/curRound');
        if ($round === null || !isset($round['period'])) {
            if ($lastHttp === 401 || tokenBermasalah($round)) tokenMati();
            echo "curRound gagal, coba lagi 5 detik...\n";
            sleep(5);
            continue;
        }
        $period = (string)$round['period'];
        $roundId = (int)($round['id'] ?? 0);
        // Jangan proses periode yang sama dua kali: kalau server masih
        // mengembalikan periode yang baru saja selesai, tunggu sampai
        // periode berikutnya muncul.
        if ($period === $lastPeriod) {
            sleep(2);
            continue;
        }
        // endTime dalam milidetik -> detik.
        $endTs = isset($round['endTime']) ? (int)((int)$round['endTime'] / 1000) : false;

        // 1. PREDIKSI dari riwayat hasil terakhir (GET /total,
        // 200 hasil). Ambil 20 terbaru untuk prediksi. Urutan daftar
        // dideteksi saat hasil baru muncul (lihat bawah); sebelum
        // terdeteksi, diasumsikan terbaru dulu.
        $pilihAcak = ['0', '1', '2'];
        $pilih = $pilihAcak[mt_rand(0, 2)];
        $histTotal = api('GET', '/multi/td/134/total');
        if (tokenBermasalah($histTotal)) {
            tokenMati();
            $histTotal = api('GET', '/multi/td/134/total');
        }
        $namaRiwayat = [];
        if ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) {
            $namaRiwayat = $histTotal['stuffNames'];
            if ($urutanTotal === 'lama-dulu') $namaRiwayat = array_reverse($namaRiwayat);
            $namaRiwayat = array_slice($namaRiwayat, 0, 20);
        }
        if (count($namaRiwayat) > 0) {
            $itemsRiwayat = [];
            foreach ($namaRiwayat as $nm) $itemsRiwayat[] = ['resultBoxStuffName' => $nm];
            $pilih = prediksiDt($itemsRiwayat, $strategy);
        }
        // Simpan daftar total saat ronde ini dimulai, untuk mendeteksi
        // hasil baru nanti (daftar bergeser satu saat ronde selesai).
        $totalAwal = ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) ? $histTotal['stuffNames'] : null;
        [$pilihTampil, $pilihBet, $catatanWl] = terapkanPolaWl('dt', $pilih);
        $predEn = namaDt($pilihTampil);
        $oddsPilih = $dtOdds[$pilihTampil] ?? 0;
        $predBetEn = namaDt($pilihBet);
        $oddsBet = $dtOdds[$pilihBet] ?? 0;
        gambarUlangHeader(); // gambar ulang logo kalau layar berubah ukuran
        echo "\033[1;33mPERIODE \033[0m: \033[1;37m$period\033[0m\n";
        echo "\033[1;32mPREDIKSI\033[0m: \033[1;36m$predEn ({$oddsPilih}x)\033[0m\n";
        if ($catatanWl !== '') echo "$catatanWl\n";
        echo "\n";

        $betStatus = '';
        if ($mode === 'predict_only') {
            echo "(predict_only)\n";
        } else {
            // 2. AUTO BET sesuai prediksi.
            // Martingale: taruhan = nominal x pengali^(kalah beruntun),
            // dibatasi martingaleMax level, setelah itu balik ke nominal awal.
            $taruhan = taruhanBerikut($loseStreak);
            // Saldo dicek ulang tiap periode karena taruhan bisa membesar.
            // Dragon Tiger memakai diamond + gold (server mengambil
            // diamond dulu, kekurangannya dari gold — sama seperti web).
            $infoBaru = api('GET', '/user/info');
            if ($lastHttp === 401 || ($infoBaru !== null && !infoAkunValid($infoBaru))) {
                tokenMati();
                $infoBaru = api('GET', '/user/info');
            }
            if ($infoBaru !== null) {
                $saldo = (float)($infoBaru['diamond'] ?? $infoBaru['data']['diamond'] ?? $saldo);
                $saldoGold = (float)($infoBaru['gold'] ?? $infoBaru['data']['gold'] ?? $saldoGold);
            }
            if (saldoDiBawahBatas()) break; // stop-loss: saldo di bawah batas user
            if (saldoTersedia() < $taruhan) {
                echo "\033[1;31mDiamond ($saldo) + Gold ($saldoGold) = " . saldoTersedia() . " lebih kecil dari taruhan ($taruhan). Bot berhenti.\033[0m\n";
                break;
            }
            echo "\033[1;36mTARUHAN \033[0m: \033[1;33m$taruhan\033[0m diamond ($predBetEn {$oddsBet}x)\n";
            $betStatus = kirimTaruhan('dt', $roundId, $period, $pilihBet, $taruhan);
            tampilSaldoTarget(); // SALDO di samping TARUHAN
        }

        // Timer hitung mundur saja (tanpa teks) + tunggu hasil.
        // Hasil dicari di /total: daftar stuffNames bergeser satu saat
        // ronde selesai (hasil baru masuk di satu ujung, yang paling
        // lama keluar di ujung lain). Hasil baru HANYA dicari setelah
        // timer habis, supaya hasil ronde sebelumnya yang telat muncul
        // tidak dikira hasil ronde ini.
        $hasil = null;
        for ($i = 0; $i < 60; $i++) {
            $sisa = ($endTs !== false) ? $endTs - time() : null;
            if ($sisa !== null && $sisa > 0) {
                echo "\r" . sprintf('%02d:%02d', (int)($sisa / 60), $sisa % 60) . '   ';
            } else {
                echo "\r00:00   ";
            }
            if (function_exists('flush')) flush();
            sleep(1);
            if ($sisa !== null && $sisa > 0) continue;
            $tot = api('GET', '/multi/td/134/total');
            if ($tot === null) {
                if ($lastHttp === 401) tokenMati();
                continue;
            }
            if (tokenBermasalah($tot)) {
                tokenMati();
                continue;
            }
            if (!isset($tot['stuffNames']) || !is_array($tot['stuffNames'])) continue;
            $baru = $tot['stuffNames'];
            if (!is_array($totalAwal) || count($baru) === 0) continue;
            if ($baru === $totalAwal) continue; // belum ada hasil baru
            // Tentukan hasil baru + arah daftar dari pergeserannya.
            $n = count($baru);
            $m = count($totalAwal);
            if ($n >= 2 && $m >= 2 && $baru[1] === $totalAwal[0]) {
                // Terbaru dulu: hasil baru di depan.
                $urutanTotal = 'baru-dulu';
                $namaHasil = (string)$baru[0];
            } elseif ($n >= 2 && $m >= 2 && $baru[0] === $totalAwal[1]) {
                // Terlama dulu: hasil baru di belakang.
                $urutanTotal = 'lama-dulu';
                $namaHasil = (string)$baru[$n - 1];
            } elseif ($urutanTotal === 'lama-dulu') {
                $namaHasil = (string)$baru[$n - 1];
            } else {
                $namaHasil = (string)$baru[0];
            }
            $hasil = ['resultBoxStuffName' => $namaHasil];
            $totalAwal = $baru;
            break;
        }
        echo "\n";
        if ($hasil === null) {
            echo "Hasil $period belum muncul setelah 60 detik, lanjut.\n";
            $lastPeriod = $period;
            continue;
        }
        $namaHasil = (string)($hasil['resultBoxStuffName'] ?? $hasil['betNumber'] ?? '');
        $aktual = hasilDt($namaHasil);
        if ($aktual === '') {
            echo "Hasil $period: $namaHasil (format tidak dikenal — kirim contoh ini ke Muse supaya parser diperbaiki), lanjut tanpa skor.\n";
            $lastPeriod = $period;
            continue;
        }
        $namaPemenang = namaDt($aktual);
        $tampilHasil = (strtoupper($namaHasil) === $namaPemenang) ? $namaPemenang : "$namaHasil ($namaPemenang)";

        // Nilai prediksi: WINN / LOSS + statistik W/L/Total/WR/WS/LS.
        // WS/LS menampilkan rekor beruntun TERBANYAK (tidak di-reset).
        catatWl($aktual === $pilihBet, $loseStreak); // riwayat W/L + siklus Auto Parlay
        $skorTotal++;
        if ($aktual === $pilihBet) {
            $skorBenar++;
            $winStreak++;
            $loseStreak = 0;
            if ($winStreak > $maxWinStreak) $maxWinStreak = $winStreak;
            $winlose = 'WINN';
        } else {
            $winStreak = 0;
            $loseStreak++;
            if ($loseStreak > $maxLoseStreak) $maxLoseStreak = $loseStreak;
            $winlose = 'LOSS';
        }
        $kalah = $skorTotal - $skorBenar;
        $wr = $skorTotal > 0 ? ($skorBenar / $skorTotal * 100) : 0;
        $bgHasil = $winlose === 'WINN' ? "\033[42m" : "\033[41m";
        echo "\033[1;37mRESULT  \033[0m: $tampilHasil  {$bgHasil} $winlose \033[0m\n";
        echo "\n";
        echo "[ \033[32mW:$skorBenar\033[0m | \033[31mL:$kalah\033[0m | Total:$skorTotal | WR:" . ($wr >= 50 ? "\033[32m" : "\033[31m") . number_format($wr, 1) . "%\033[0m | WS:$winStreak/$maxWinStreak | LS:$loseStreak/$maxLoseStreak ]\n";

        if ($betStatus === 'terkirim') {
            // Ambil riwayat taruhan saya untuk menampilkan hasil taruhan.
            $mine = api('GET', '/multi/td/134/order?page=1&count=10');
            if ($mine !== null && isset($mine['items']) && is_array($mine['items'])) {
                foreach ($mine['items'] as $o) {
                    if ((string)($o['period'] ?? '') !== $period) continue;
                    $win = (float)($o['betWinAmount'] ?? 0);
                    $ket = $win > 0 ? 'MENANG' : 'KALAH';
                    echo "Taruhan: $ket, menang: $win diamond\n";
                    break;
                }
            }
            // Saldo terbaru setelah periode ini.
            $info2 = api('GET', '/user/info');
            if ($info2 !== null) {
                $saldo2 = (float)($info2['diamond'] ?? $info2['data']['diamond'] ?? $saldo);
                $saldoGold2 = (float)($info2['gold'] ?? $info2['data']['gold'] ?? $saldoGold);
                echo "Diamond: " . number_format($saldo2, 2, '.', '') . " | Gold: " . number_format($saldoGold2, 2, '.', '') . "\n";
                $saldo = $saldo2;
                $saldoGold = $saldoGold2;
            }
        }
        $capaiTarget = tampilSaldoTarget($mode === 'predict_only'); // auto_bet: SALDO sudah di TARUHAN
        echo "\n";
        $lastPeriod = $period;
        if ($capaiTarget) break;
    }
}

// ---------- LOOP 5D LOTRE (SUM / Posisi A-E) ----------
// Format tampilan per periode (SUM):
//   PERIODE : 202612085674
//   PREDIKSI: HIGH (2x) [SUM]
//
//   00:12   (timer hitung mundur saja, update tiap detik)
//   RESULT  : 9,1,7,2,3 = 22 (LOW, EVEN)  WINN
//
//   [ W:0 | L:1 | Total:1 | WR:0.0% | WS:0/0 | LS:1/1 ]
// Posisi A-E: PREDIKSI "A HIGH (2x)", RESULT "9,1,7,2,3 (A=9, HIGH)".
function jalankan5d(): void
{
    global $mode, $strategy, $nominal, $martingale, $martingaleMax, $martingaleMult, $type5d, $lastHttp, $saldo, $saldoGold, $minBet, $pasar5d, $tab5d;
    $skorBenar = 0;
    $skorTotal = 0;
    $winStreak = 0;
    $loseStreak = 0;
    $maxWinStreak = 0;
    $maxLoseStreak = 0;
    $lastPeriod = '';
    // Daftar stuffNames di /total 5D urutannya TERLAMA dulu
    // (situs membaliknya jadi terbaru dulu) — jadi hasil baru
    // muncul di belakang. Asumsi awal 'lama-dulu'.
    $urutanTotal = 'lama-dulu';
    // Posisi A-E bergiliran: tiap posisi dipertaruhkan 2 ronde
    // (High lalu Low) sebelum pindah ke posisi berikut — A High,
    // A Low, B High, B Low, C High, C Low, D High, D Low, E High,
    // E Low, lalu kembali ke A High, dan seterusnya.
    $posisiHuruf = ['A', 'B', 'C', 'D', 'E'];
    $rondePosisi = 0;

    while (true) {
        $round = api('GET', "/multi/5d/$type5d/curRound");
        if ($round === null || !isset($round['period'])) {
            if ($lastHttp === 401 || tokenBermasalah($round)) tokenMati();
            echo "curRound gagal, coba lagi 5 detik...\n";
            sleep(5);
            continue;
        }
        $period = (string)$round['period'];
        $roundId = (int)($round['id'] ?? 0);
        // Jangan proses periode yang sama dua kali.
        if ($period === $lastPeriod) {
            sleep(2);
            continue;
        }
        // endTime dalam milidetik -> detik.
        $endTs = isset($round['endTime']) ? (int)((int)$round['endTime'] / 1000) : false;
        // Batas tunggu hasil: durasi ronde + 30 detik (ronde 3 menit
        // butuh lebih dari batas 60 detik di game lain).
        $batasTunggu = 60;
        if ($endTs !== false && isset($round['startTime'])) {
            $durasi = (int)((int)$round['endTime'] / 1000) - (int)((int)$round['startTime'] / 1000);
            if ($durasi > 0) $batasTunggu = max(60, $durasi + 30);
        }

        // 1. PILIH TARUHAN ronde ini.
        // SUM: prediksi dari riwayat hasil terakhir (GET /total).
        // Posisi A-E: giliran tetap (A High, A Low, B High, B Low,
        // C High, C Low, D High, D Low, E High, E Low, lalu kembali
        // ke A High) — tidak pakai riwayat, posisi dan High/Low
        // maju tiap ronde (posisi bertahan 2 ronde).
        // stuffNames di /total 5D urutannya terlama dulu — dibalik
        // dulu supaya terbaru dulu, lalu ambil 20 terbaru.
        $histTotal = api('GET', "/multi/5d/$type5d/total");
        if (tokenBermasalah($histTotal)) {
            tokenMati();
            $histTotal = api('GET', "/multi/5d/$type5d/total");
        }
        // Simpan daftar total saat ronde ini dimulai, untuk mendeteksi
        // hasil baru nanti (daftar bergeser satu saat ronde selesai).
        $totalAwal = ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) ? $histTotal['stuffNames'] : null;
        if ($pasar5d === 'posisi') {
            // Posisi bertahan 2 ronde (High lalu Low): bagi counter
            // dengan 2 sebelum modulo 5. High/Low tetap selang-seling
            // tiap ronde (genap High, ganjil Low).
            $posisiIdx = ((int)($rondePosisi / 2)) % 5;
            $tinggi = ($rondePosisi % 2 === 0); // High, Low, High, Low, ...
            $rondePosisi++;
            $tab5d = $posisiIdx; // tab 0-4 = A-E
            $pilih = $tinggi ? '13' : '12'; // 13 High, 12 Low
            $predEn = $posisiHuruf[$posisiIdx] . ' ' . ($pilih === '13' ? 'HIGH' : 'LOW');
        } else {
            $tab5d = 5; // SUM
            $pilihAcak = ['10', '11', '12', '13'];
            $pilih = $pilihAcak[mt_rand(0, 3)];
            $namaRiwayat = [];
            if ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) {
                $namaRiwayat = array_reverse($histTotal['stuffNames']);
                $namaRiwayat = array_slice($namaRiwayat, 0, 20);
            }
            if (count($namaRiwayat) > 0) {
                $itemsRiwayat = [];
                foreach ($namaRiwayat as $nm) $itemsRiwayat[] = ['resultBoxStuffName' => $nm];
                $pilih = prediksi5d($itemsRiwayat, $strategy);
            }
            $predEn = nama5d($pilih);
        }
        [$pilihTampil, $pilihBet, $catatanWl] = terapkanPolaWl('5d', $pilih);
        if ($pasar5d === 'posisi') {
            $predEn = $posisiHuruf[$tab5d] . ' ' . ($pilihTampil === '13' ? 'HIGH' : 'LOW');
            $predBetEn = $posisiHuruf[$tab5d] . ' ' . ($pilihBet === '13' ? 'HIGH' : 'LOW');
        } else {
            $predEn = nama5d($pilihTampil);
            $predBetEn = nama5d($pilihBet);
        }
        gambarUlangHeader(); // gambar ulang logo kalau layar berubah ukuran
        echo "\033[1;33mPERIODE \033[0m: \033[1;37m$period\033[0m\n";
        echo "\033[1;32mPREDIKSI\033[0m: \033[1;36m$predEn (2x)" . ($pasar5d === 'posisi' ? '' : ' [SUM]') . "\033[0m\n";
        if ($catatanWl !== '') echo "$catatanWl\n";
        echo "\n";

        $betStatus = '';
        if ($mode === 'predict_only') {
            echo "(predict_only)\n";
        } else {
            // 2. AUTO BET sesuai prediksi (saldo gold, seperti WinGo).
            // Martingale: taruhan = nominal x pengali^(kalah beruntun),
            // dibatasi martingaleMax level, setelah itu balik ke nominal awal.
            $taruhan = taruhanBerikut($loseStreak);
            // Saldo dicek ulang tiap periode karena taruhan bisa membesar.
            // Server mengambil diamond dulu, kekurangannya dari gold
            // (sama seperti web) — jadi yang dicek diamond + gold.
            $infoBaru = api('GET', '/user/info');
            if ($lastHttp === 401 || ($infoBaru !== null && !infoAkunValid($infoBaru))) {
                tokenMati();
                $infoBaru = api('GET', '/user/info');
            }
            if ($infoBaru !== null) {
                $saldo = (float)($infoBaru['diamond'] ?? $infoBaru['data']['diamond'] ?? $saldo);
                $saldoGold = (float)($infoBaru['gold'] ?? $infoBaru['data']['gold'] ?? $saldoGold);
            }
            if (saldoDiBawahBatas()) break; // stop-loss: saldo di bawah batas user
            if (saldoTersedia() < $taruhan) {
                echo "\033[1;31mDiamond ($saldo) + Gold ($saldoGold) = " . saldoTersedia() . " lebih kecil dari taruhan ($taruhan). Bot berhenti.\033[0m\n";
                break;
            }
            echo "\033[1;36mTARUHAN \033[0m: \033[1;33m$taruhan\033[0m koin (" . ($pasar5d === 'posisi' ? '' : 'SUM ') . "$predBetEn 2x)\n";
            $betStatus = kirimTaruhan('5d', $roundId, $period, $pilihBet, $taruhan);
            tampilSaldoTarget(); // SALDO di samping TARUHAN
        }

        // Timer hitung mundur saja (tanpa teks) + tunggu hasil.
        // Hasil dicari di /total: daftar stuffNames bergeser satu saat
        // ronde selesai. Hasil baru HANYA dicari setelah timer habis,
        // supaya hasil ronde sebelumnya yang telat muncul tidak dikira
        // hasil ronde ini.
        $hasil = null;
        for ($i = 0; $i < $batasTunggu; $i++) {
            $sisa = ($endTs !== false) ? $endTs - time() : null;
            if ($sisa !== null && $sisa > 0) {
                echo "\r" . sprintf('%02d:%02d', (int)($sisa / 60), $sisa % 60) . '   ';
            } else {
                echo "\r00:00   ";
            }
            if (function_exists('flush')) flush();
            sleep(1);
            if ($sisa !== null && $sisa > 0) continue;
            $tot = api('GET', "/multi/5d/$type5d/total");
            if ($tot === null) {
                if ($lastHttp === 401) tokenMati();
                continue;
            }
            if (tokenBermasalah($tot)) {
                tokenMati();
                continue;
            }
            if (!isset($tot['stuffNames']) || !is_array($tot['stuffNames'])) continue;
            $baru = $tot['stuffNames'];
            if (!is_array($totalAwal) || count($baru) === 0) continue;
            if ($baru === $totalAwal) continue; // belum ada hasil baru
            // Tentukan hasil baru + arah daftar dari pergeserannya.
            $n = count($baru);
            $m = count($totalAwal);
            if ($n >= 2 && $m >= 2 && $baru[1] === $totalAwal[0]) {
                // Terbaru dulu: hasil baru di depan.
                $urutanTotal = 'baru-dulu';
                $namaHasil = (string)$baru[0];
            } elseif ($n >= 2 && $m >= 2 && $baru[0] === $totalAwal[1]) {
                // Terlama dulu: hasil baru di belakang.
                $urutanTotal = 'lama-dulu';
                $namaHasil = (string)$baru[$n - 1];
            } elseif ($urutanTotal === 'lama-dulu') {
                $namaHasil = (string)$baru[$n - 1];
            } else {
                $namaHasil = (string)$baru[0];
            }
            $hasil = ['resultBoxStuffName' => $namaHasil];
            $totalAwal = $baru;
            break;
        }
        echo "\n";
        if ($hasil === null) {
            echo "Hasil $period belum muncul setelah $batasTunggu detik, lanjut.\n";
            $lastPeriod = $period;
            continue;
        }
        $namaHasil = (string)($hasil['resultBoxStuffName'] ?? $hasil['betNumber'] ?? '');
        $sum = sum5d($namaHasil);
        if ($sum === null) {
            echo "Hasil $period: $namaHasil (format tidak dikenal — kirim contoh ini ke Muse supaya parser diperbaiki), lanjut tanpa skor.\n";
            $lastPeriod = $period;
            continue;
        }
        // Nilai prediksi: WINN / LOSS + statistik W/L/Total/WR/WS/LS.
        // WS/LS menampilkan rekor beruntun TERBANYAK (tidak di-reset).
        $menang = false;
        if ($pasar5d === 'posisi') {
            // Posisi A-E: cek angka di posisi yang dipertaruhkan.
            // High = angka 5-9, Low = angka 0-4 (aturan situs).
            $angkaHasil = angka5d($namaHasil);
            $d = $angkaHasil[$posisiIdx] ?? null;
            if ($d === null) {
                echo "Hasil $period: $namaHasil (posisi tidak dikenal), lanjut tanpa skor.\n";
                $lastPeriod = $period;
                continue;
            }
            $hlDigit = ($d >= 5) ? 'H' : 'L';
            $namaHasilTampil = "$namaHasil (" . $posisiHuruf[$posisiIdx] . "=$d, " . ($hlDigit === 'H' ? 'HIGH' : 'LOW') . ')';
            $menang = ($pilihBet === '13') ? ($hlDigit === 'H') : ($hlDigit === 'L');
        } else {
            $hlHasil = $sum >= 23 ? 'H' : 'L';
            $oeHasil = ($sum % 2 === 1) ? 'O' : 'E';
            $namaHasilTampil = "$namaHasil = $sum (" . ($hlHasil === 'H' ? 'HIGH' : 'LOW') . ', ' . ($oeHasil === 'O' ? 'ODD' : 'EVEN') . ')';
            if ($pilihBet === '13') $menang = $hlHasil === 'H';
            elseif ($pilihBet === '12') $menang = $hlHasil === 'L';
            elseif ($pilihBet === '11') $menang = $oeHasil === 'O';
            elseif ($pilihBet === '10') $menang = $oeHasil === 'E';
        }
        catatWl($menang, $loseStreak); // riwayat W/L + siklus Auto Parlay
        $skorTotal++;
        if ($menang) {
            $skorBenar++;
            $winStreak++;
            $loseStreak = 0;
            if ($winStreak > $maxWinStreak) $maxWinStreak = $winStreak;
            $winlose = 'WINN';
        } else {
            $winStreak = 0;
            $loseStreak++;
            if ($loseStreak > $maxLoseStreak) $maxLoseStreak = $loseStreak;
            $winlose = 'LOSS';
        }
        $kalah = $skorTotal - $skorBenar;
        $wr = $skorTotal > 0 ? ($skorBenar / $skorTotal * 100) : 0;
        $bgHasil = $winlose === 'WINN' ? "\033[42m" : "\033[41m";
        echo "\033[1;37mRESULT  \033[0m: $namaHasilTampil  {$bgHasil} $winlose \033[0m\n";
        echo "\n";
        echo "[ \033[32mW:$skorBenar\033[0m | \033[31mL:$kalah\033[0m | Total:$skorTotal | WR:" . ($wr >= 50 ? "\033[32m" : "\033[31m") . number_format($wr, 1) . "%\033[0m | WS:$winStreak/$maxWinStreak | LS:$loseStreak/$maxLoseStreak ]\n";

        if ($betStatus === 'terkirim') {
            // Ambil riwayat taruhan saya untuk menampilkan hasil taruhan.
            $mine = api('GET', "/multi/5d/$type5d/order?page=1&count=10");
            if ($mine !== null && isset($mine['items']) && is_array($mine['items'])) {
                foreach ($mine['items'] as $o) {
                    if ((string)($o['period'] ?? '') !== $period) continue;
                    $win = (float)($o['betWinAmount'] ?? 0);
                    $ket = $win > 0 ? 'MENANG' : 'KALAH';
                    echo "Taruhan: $ket, menang: $win koin\n";
                    break;
                }
            }
            // Saldo terbaru setelah periode ini (diamond + gold).
            $info2 = api('GET', '/user/info');
            if ($info2 !== null) {
                $saldo2 = (float)($info2['diamond'] ?? $info2['data']['diamond'] ?? $saldo);
                $saldoGold2 = (float)($info2['gold'] ?? $info2['data']['gold'] ?? $saldoGold);
                echo "Diamond: " . number_format($saldo2, 2, '.', '') . " | Gold: " . number_format($saldoGold2, 2, '.', '') . "\n";
                $saldo = $saldo2;
                $saldoGold = $saldoGold2;
            }
        }
        $capaiTarget = tampilSaldoTarget($mode === 'predict_only'); // auto_bet: SALDO sudah di TARUHAN
        echo "\n";
        $lastPeriod = $period;
        if ($capaiTarget) break;
    }
}

// ---------- LOOP HILO ----------
// Format tampilan per periode:
//   PERIODE : 121121685
//   PREDIKSI: RED (2x)
//
//   06:54   (timer hitung mundur saja, update tiap detik)
//   RESULT  : hearts-4 (RED, 2~9)  WINN
//
//   [ W:0 | L:1 | Total:1 | WR:0.0% | WS:0/0 | LS:1/1 ]
// Joker ("JOKER") bukan RED/BLACK/J,Q,K,A — semua taruhan kalah.
function jalankanHilo(): void
{
    global $mode, $strategy, $nominal, $martingale, $martingaleMax, $martingaleMult, $lastHttp, $saldo, $saldoGold, $minBet, $hiloTaruhan;
    $skorBenar = 0;
    $skorTotal = 0;
    $winStreak = 0;
    $loseStreak = 0;
    $maxWinStreak = 0;
    $maxLoseStreak = 0;
    $lastPeriod = '';
    // Daftar stuffNames di /total HiLo urutannya TERBARU dulu
    // (Last 100 Rolls di situs mengambil 100 pertama) — jadi hasil
    // baru muncul di depan. Asumsi awal 'baru-dulu'.
    $urutanTotal = 'baru-dulu';

    while (true) {
        $round = api('GET', '/multi/roulette/127/curRound');
        if ($round === null || !isset($round['period'])) {
            if ($lastHttp === 401 || tokenBermasalah($round)) tokenMati();
            echo "curRound gagal, coba lagi 5 detik...\n";
            sleep(5);
            continue;
        }
        $period = (string)$round['period'];
        $roundId = (int)($round['id'] ?? 0);
        // Jangan proses periode yang sama dua kali.
        if ($period === $lastPeriod) {
            sleep(2);
            continue;
        }
        // endTime dalam milidetik -> detik.
        $endTs = isset($round['endTime']) ? (int)((int)$round['endTime'] / 1000) : false;
        // Batas tunggu hasil: durasi ronde + 30 detik.
        $batasTunggu = 60;
        if ($endTs !== false && isset($round['startTime'])) {
            $durasi = (int)((int)$round['endTime'] / 1000) - (int)((int)$round['startTime'] / 1000);
            if ($durasi > 0) $batasTunggu = max(60, $durasi + 30);
        }

        // 1. PREDIKSI dari riwayat hasil terakhir (GET /total).
        // stuffNames terbaru dulu — ambil 20 terbaru.
        $pilihAcak = ['red', 'black', 'face'];
        $pilih = $pilihAcak[mt_rand(0, 2)];
        $histTotal = api('GET', '/multi/roulette/127/total');
        if (tokenBermasalah($histTotal)) {
            tokenMati();
            $histTotal = api('GET', '/multi/roulette/127/total');
        }
        $namaRiwayat = [];
        if ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) {
            $namaRiwayat = array_slice($histTotal['stuffNames'], 0, 20);
        }
        if (count($namaRiwayat) > 0) {
            $itemsRiwayat = [];
            foreach ($namaRiwayat as $nm) $itemsRiwayat[] = ['resultBoxStuffName' => $nm];
            $pilih = prediksiHilo($itemsRiwayat, $strategy);
        }
        // Simpan daftar total saat ronde ini dimulai, untuk mendeteksi
        // hasil baru nanti (daftar bergeser satu saat ronde selesai).
        $totalAwal = ($histTotal !== null && isset($histTotal['stuffNames']) && is_array($histTotal['stuffNames'])) ? $histTotal['stuffNames'] : null;
        [$pilihTampil, $pilihBet, $catatanWl] = terapkanPolaWl('hilo', $pilih);
        $namaPilih = ['red' => 'RED', 'black' => 'BLACK', 'face' => 'J,Q,K,A'][$pilihTampil] ?? $pilihTampil;
        $oddsPilih = $hiloTaruhan[$pilihTampil]['odds'] ?? 2.0;
        $namaBet = ['red' => 'RED', 'black' => 'BLACK', 'face' => 'J,Q,K,A'][$pilihBet] ?? $pilihBet;
        $oddsBet = $hiloTaruhan[$pilihBet]['odds'] ?? 2.0;
        $predEn = $namaPilih;
        gambarUlangHeader(); // gambar ulang logo kalau layar berubah ukuran
        echo "\033[1;33mPERIODE \033[0m: \033[1;37m$period\033[0m\n";
        echo "\033[1;32mPREDIKSI\033[0m: \033[1;36m$predEn (" . sprintf('%g', $oddsPilih) . "x)\033[0m\n";
        if ($catatanWl !== '') echo "$catatanWl\n";
        echo "\n";

        $betStatus = '';
        if ($mode === 'predict_only') {
            echo "(predict_only)\n";
        } else {
            // 2. AUTO BET sesuai prediksi (saldo diamond + gold).
            // Martingale: taruhan = nominal x pengali^(kalah beruntun),
            // dibatasi martingaleMax level, setelah itu balik ke nominal awal.
            // Pilihan hanya RED/BLACK (2x) dan J,Q,K,A (3x) — 2~9
            // dihapus v2.4.5 — jadi progresi pengali biasa sudah
            // menutup kerugian (menang J,Q,K,A profitnya besar,
            // misal rugi 7000, taruhan 8000 menang = +9000).
            $taruhan = taruhanBerikut($loseStreak);
            // Saldo dicek ulang tiap periode karena taruhan bisa membesar.
            // Server mengambil diamond dulu, kekurangannya dari gold
            // (sama seperti web) — jadi yang dicek diamond + gold.
            $infoBaru = api('GET', '/user/info');
            if ($lastHttp === 401 || ($infoBaru !== null && !infoAkunValid($infoBaru))) {
                tokenMati();
                $infoBaru = api('GET', '/user/info');
            }
            if ($infoBaru !== null) {
                $saldo = (float)($infoBaru['diamond'] ?? $infoBaru['data']['diamond'] ?? $saldo);
                $saldoGold = (float)($infoBaru['gold'] ?? $infoBaru['data']['gold'] ?? $saldoGold);
            }
            if (saldoDiBawahBatas()) break; // stop-loss: saldo di bawah batas user
            if (saldoTersedia() < $taruhan) {
                echo "\033[1;31mDiamond ($saldo) + Gold ($saldoGold) = " . saldoTersedia() . " lebih kecil dari taruhan ($taruhan). Bot berhenti.\033[0m\n";
                break;
            }
            echo "\033[1;36mTARUHAN \033[0m: \033[1;33m$taruhan\033[0m diamond ($namaBet " . sprintf('%g', $oddsBet) . "x)\n";
            $betStatus = kirimTaruhan('hilo', $roundId, $period, $pilihBet, $taruhan);
            tampilSaldoTarget(); // SALDO di samping TARUHAN
        }

        // Timer hitung mundur saja (tanpa teks) + tunggu hasil.
        // Hasil dicari di /total: daftar stuffNames bergeser satu saat
        // ronde selesai. Hasil baru HANYA dicari setelah timer habis,
        // supaya hasil ronde sebelumnya yang telat muncul tidak dikira
        // hasil ronde ini.
        $hasil = null;
        for ($i = 0; $i < $batasTunggu; $i++) {
            $sisa = ($endTs !== false) ? $endTs - time() : null;
            if ($sisa !== null && $sisa > 0) {
                echo "\r" . sprintf('%02d:%02d', (int)($sisa / 60), $sisa % 60) . '   ';
            } else {
                echo "\r00:00   ";
            }
            if (function_exists('flush')) flush();
            sleep(1);
            if ($sisa !== null && $sisa > 0) continue;
            $tot = api('GET', '/multi/roulette/127/total');
            if ($tot === null) {
                if ($lastHttp === 401) tokenMati();
                continue;
            }
            if (tokenBermasalah($tot)) {
                tokenMati();
                continue;
            }
            if (!isset($tot['stuffNames']) || !is_array($tot['stuffNames'])) continue;
            $baru = $tot['stuffNames'];
            if (!is_array($totalAwal) || count($baru) === 0) continue;
            if ($baru === $totalAwal) continue; // belum ada hasil baru
            // Tentukan hasil baru + arah daftar dari pergeserannya.
            $n = count($baru);
            $m = count($totalAwal);
            if ($n >= 2 && $m >= 2 && $baru[1] === $totalAwal[0]) {
                // Terbaru dulu: hasil baru di depan.
                $urutanTotal = 'baru-dulu';
                $namaHasil = (string)$baru[0];
            } elseif ($n >= 2 && $m >= 2 && $baru[0] === $totalAwal[1]) {
                // Terlama dulu: hasil baru di belakang.
                $urutanTotal = 'lama-dulu';
                $namaHasil = (string)$baru[$n - 1];
            } elseif ($urutanTotal === 'lama-dulu') {
                $namaHasil = (string)$baru[$n - 1];
            } else {
                $namaHasil = (string)$baru[0];
            }
            $hasil = ['resultBoxStuffName' => $namaHasil];
            $totalAwal = $baru;
            break;
        }
        echo "\n";
        if ($hasil === null) {
            echo "Hasil $period belum muncul setelah $batasTunggu detik, lanjut.\n";
            $lastPeriod = $period;
            continue;
        }
        $namaHasil = (string)($hasil['resultBoxStuffName'] ?? $hasil['betNumber'] ?? '');
        $kartu = kartuHilo($namaHasil);
        if ($kartu === null) {
            echo "Hasil $period: $namaHasil (format tidak dikenal — kirim contoh ini ke Muse supaya parser diperbaiki), lanjut tanpa skor.\n";
            $lastPeriod = $period;
            continue;
        }
        if ($kartu['warna'] === 'J') {
            $namaHasilTampil = "$namaHasil (JOKER)";
            $menang = false; // Joker bukan RED/BLACK/J,Q,K,A
        } else {
            $warnaHasil = $kartu['warna'] === 'R' ? 'RED' : 'BLACK';
            $kelompokHasil = in_array($kartu['rank'], ['J', 'Q', 'K', 'A'], true) ? 'J,Q,K,A' : '2~9';
            $namaHasilTampil = "$namaHasil ($warnaHasil, $kelompokHasil)";
            $menang = false;
            if ($pilihBet === 'red') $menang = $kartu['warna'] === 'R';
            elseif ($pilihBet === 'black') $menang = $kartu['warna'] === 'B';
            elseif ($pilihBet === 'face') $menang = $kelompokHasil === 'J,Q,K,A';
        }

        // Nilai prediksi: WINN / LOSS + statistik W/L/Total/WR/WS/LS.
        // WS/LS menampilkan rekor beruntun TERBANYAK (tidak di-reset).
        catatWl($menang, $loseStreak); // riwayat W/L + siklus Auto Parlay
        $skorTotal++;
        if ($menang) {
            $skorBenar++;
            $winStreak++;
            $loseStreak = 0;
            if ($winStreak > $maxWinStreak) $maxWinStreak = $winStreak;
            $winlose = 'WINN';
        } else {
            $winStreak = 0;
            $loseStreak++;
            if ($loseStreak > $maxLoseStreak) $maxLoseStreak = $loseStreak;
            $winlose = 'LOSS';
        }
        $kalah = $skorTotal - $skorBenar;
        $wr = $skorTotal > 0 ? ($skorBenar / $skorTotal * 100) : 0;
        $bgHasil = $winlose === 'WINN' ? "\033[42m" : "\033[41m";
        echo "\033[1;37mRESULT  \033[0m: $namaHasilTampil  {$bgHasil} $winlose \033[0m\n";
        echo "\n";
        echo "[ \033[32mW:$skorBenar\033[0m | \033[31mL:$kalah\033[0m | Total:$skorTotal | WR:" . ($wr >= 50 ? "\033[32m" : "\033[31m") . number_format($wr, 1) . "%\033[0m | WS:$winStreak/$maxWinStreak | LS:$loseStreak/$maxLoseStreak ]\n";

        if ($betStatus === 'terkirim') {
            // Ambil riwayat taruhan saya untuk menampilkan hasil taruhan.
            $mine = api('GET', '/multi/hilo/127/order?page=1&count=10');
            if ($mine !== null && isset($mine['items']) && is_array($mine['items'])) {
                foreach ($mine['items'] as $o) {
                    if ((string)($o['period'] ?? '') !== $period) continue;
                    $win = (float)($o['betWinAmount'] ?? 0);
                    $ket = $win > 0 ? 'MENANG' : 'KALAH';
                    echo "Taruhan: $ket, menang: $win diamond\n";
                    break;
                }
            }
            // Saldo terbaru setelah periode ini (diamond + gold).
            $info2 = api('GET', '/user/info');
            if ($info2 !== null) {
                $saldo2 = (float)($info2['diamond'] ?? $info2['data']['diamond'] ?? $saldo);
                $saldoGold2 = (float)($info2['gold'] ?? $info2['data']['gold'] ?? $saldoGold);
                echo "Diamond: " . number_format($saldo2, 2, '.', '') . " | Gold: " . number_format($saldoGold2, 2, '.', '') . "\n";
                $saldo = $saldo2;
                $saldoGold = $saldoGold2;
            }
        }
        $capaiTarget = tampilSaldoTarget($mode === 'predict_only'); // auto_bet: SALDO sudah di TARUHAN
        echo "\n";
        $lastPeriod = $period;
        if ($capaiTarget) break;
    }
}

// ---------- JALANKAN GAME YANG DIPILIH ----------
// Layar bersih untuk ronde-ronde berikutnya: logo di atas,
// satu baris ringkasan sesi di bawahnya.
tampilBanner();
cetakRingkasanSesi();
// Patokan ukuran terminal saat bot mulai jalan (untuk deteksi resize).
$ukuranLayarAwal = ukuranLayar();
if ($game === 'wingo') {
    jalankanWingo();
} elseif ($game === 'x50') {
    jalankanX50();
} elseif ($game === 'dice') {
    jalankanDice();
} elseif ($game === 'dt') {
    jalankanDt();
} elseif ($game === 'hilo') {
    jalankanHilo();
} else {
    jalankan5d();
}
