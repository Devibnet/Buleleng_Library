<!DOCTYPE html>
<html lang="id">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Kode Verifikasi Email ATLAS</title>
  <style>
    body {
      margin: 0;
      padding: 0;
      background-color: #f1f5f9;
      font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;
      color: #1e293b;
      line-height: 1.6;
    }
    .wrapper {
      max-width: 560px;
      margin: 30px auto;
      background: #ffffff;
      border-radius: 16px;
      overflow: hidden;
      border: 1px solid #e2e8f0;
    }
    .header {
      background-color: #0B2256;
      padding: 24px 32px;
      text-align: center;
      color: #ffffff;
    }
    .header h1 {
      margin: 0;
      font-size: 17px;
      font-weight: 800;
    }
    .header p {
      margin: 4px 0 0;
      font-size: 12px;
      color: #93c5fd;
    }
    .content {
      padding: 32px;
      font-size: 14px;
    }
    .code {
      margin: 24px 0;
      padding: 18px 0;
      text-align: center;
      background: #f8fafc;
      border: 1px solid #e2e8f0;
      border-radius: 12px;
      font-size: 32px;
      font-weight: 800;
      letter-spacing: 10px;
      color: #0B2256;
      font-family: 'SFMono-Regular', Consolas, 'Liberation Mono', monospace;
    }
    .muted {
      font-size: 12px;
      color: #64748b;
    }
    .footer {
      background-color: #f8fafc;
      padding: 18px 32px;
      text-align: center;
      border-top: 1px solid #e2e8f0;
      font-size: 11px;
      color: #64748b;
    }
  </style>
</head>
<body>
  <div class="wrapper">
    <div class="header">
      <h1>Verifikasi Email Pendaftaran</h1>
      <p>Perpustakaan Daerah Kabupaten Buleleng (ATLAS)</p>
    </div>
    <div class="content">
      <p>Masukkan kode berikut di halaman pendaftaran untuk melanjutkan ke pengisian data diri:</p>
      <div class="code">{{ $code }}</div>
      <p>Kode berlaku {{ $expiresMinutes }} menit. Jangan berikan kode ini kepada siapa pun, termasuk petugas perpustakaan.</p>
      <p class="muted">Tidak merasa mendaftar? Abaikan email ini. Tanpa kode ini, tidak ada akun yang dibuat dengan email Anda.</p>
    </div>
    <div class="footer">
      Email ini dikirim otomatis oleh sistem ATLAS. Mohon tidak membalas email ini.
    </div>
  </div>
</body>
</html>
