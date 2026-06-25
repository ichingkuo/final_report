<?php
$genderLabels = ['male' => '男', 'female' => '女'];
$ageLabels = [
  'under18' => '18以下',
  '18-25' => '18～25',
  '26-30' => '26～30',
  '31-35' => '31～35',
  '36-40' => '36～40',
  '41-65' => '41～65',
  '66-99' => '66～99',
];
$roleLabels = ['user' => '樂迷', 'shopper' => '店家', 'admin' => '管理員'];
$genderStats = array_fill_keys(array_keys($genderLabels), 0);
$ageStats = array_fill_keys(array_keys($ageLabels), 0);
$totalUsers = 0;
$recentUsers = [];
$error = '';

$configPath = __DIR__ . DIRECTORY_SEPARATOR . 'db_config.php';
if (!file_exists($configPath)) {
  $error = '找不到 db_config.php，請先把 db_config.example.php 複製成 db_config.php 並填入資料庫連線資料。';
} else {
  try {
    $config = require $configPath;
    $dsn = sprintf(
      'mysql:host=%s;port=%d;dbname=%s;charset=%s',
      $config['host'],
      $config['port'] ?? 3306,
      $config['database'],
      $config['charset'] ?? 'utf8mb4'
    );
    $pdo = new PDO($dsn, $config['username'], $config['password'], [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $pdo->exec("CREATE TABLE IF NOT EXISTS live_users (
      id BIGINT UNSIGNED PRIMARY KEY AUTO_INCREMENT,
      frontend_id VARCHAR(40) NULL,
      name VARCHAR(100) NOT NULL,
      email VARCHAR(180) NOT NULL UNIQUE,
      role VARCHAR(40) NOT NULL DEFAULT 'user',
      gender VARCHAR(20) NOT NULL,
      age_group VARCHAR(20) NOT NULL,
      created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
      updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

    $totalUsers = (int)$pdo->query("SELECT COUNT(*) FROM live_users")->fetchColumn();
    foreach ($pdo->query("SELECT gender, COUNT(*) AS total FROM live_users WHERE gender <> '' GROUP BY gender") as $row) {
      if (isset($genderStats[$row['gender']])) $genderStats[$row['gender']] = (int)$row['total'];
    }
    foreach ($pdo->query("SELECT age_group, COUNT(*) AS total FROM live_users WHERE age_group <> '' GROUP BY age_group") as $row) {
      if (isset($ageStats[$row['age_group']])) $ageStats[$row['age_group']] = (int)$row['total'];
    }
    $recentUsers = $pdo->query("SELECT name, role, gender, age_group, created_at FROM live_users ORDER BY created_at DESC LIMIT 10")->fetchAll();
  } catch (Throwable $e) {
    $error = '資料庫連線或查詢失敗：' . $e->getMessage();
  }
}

$genderRows = [['性別', '人數']];
foreach ($genderLabels as $key => $label) {
  $genderRows[] = [$label, (int)$genderStats[$key]];
}

$ageRows = [['年齡區間', '人數', ['role' => 'style']]];
$ageColors = ['#ff2d78', '#ff9800', '#2de2e6', '#9b4edd', '#22d3a0', '#ffe66d', '#f97316'];
$i = 0;
foreach ($ageLabels as $key => $label) {
  $ageRows[] = [$label, (int)$ageStats[$key], $ageColors[$i % count($ageColors)]];
  $i++;
}
?>
<!DOCTYPE html>
<html lang="zh-Hant">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>後台數據｜高屏祭總匯</title>
<script type="text/javascript" src="https://www.gstatic.com/charts/loader.js"></script>
<style>
:root{--bg:#070711;--card:#121222;--card2:#18182c;--text:#f7f3ff;--muted:#9690bd;--pink:#ff2d78;--purple:#9b4edd;--cyan:#2de2e6;--border:rgba(255,255,255,.1)}
*{box-sizing:border-box}
body{margin:0;background:radial-gradient(circle at 20% 0,rgba(255,45,120,.22),transparent 32%),radial-gradient(circle at 85% 25%,rgba(45,226,230,.16),transparent 30%),var(--bg);color:var(--text);font-family:"Noto Sans TC","Microsoft JhengHei",Arial,sans-serif}
.wrap{max-width:1220px;margin:0 auto;padding:36px 20px 56px}
.top{display:flex;align-items:center;justify-content:space-between;gap:16px;margin-bottom:26px}
.brand{font-size:32px;font-weight:900;color:var(--pink);letter-spacing:.04em}
.btn{display:inline-flex;align-items:center;gap:8px;border:1px solid var(--border);background:rgba(255,255,255,.05);color:var(--text);text-decoration:none;border-radius:10px;padding:10px 16px;font-weight:800}
.btn:hover{border-color:var(--pink);color:#fff}
.grid{display:grid;grid-template-columns:repeat(12,1fr);gap:18px}
.card{background:linear-gradient(180deg,rgba(255,255,255,.06),rgba(255,255,255,.025));border:1px solid var(--border);border-radius:14px;padding:20px;box-shadow:0 18px 50px rgba(0,0,0,.28)}
.stat{grid-column:span 4}
.chart{grid-column:span 6}
.wide{grid-column:span 12}
.n{font-size:44px;font-weight:900;color:var(--cyan);line-height:1}
.label{color:var(--muted);font-size:14px;margin-top:8px}
.title{font-size:20px;font-weight:900;margin-bottom:14px}
.google-chart{width:100%;height:430px;background:#fff;border-radius:10px;overflow:hidden}
table{width:100%;border-collapse:collapse;font-size:14px}
th,td{text-align:left;padding:12px 10px;border-bottom:1px solid var(--border)}
th{color:var(--muted);font-weight:800}
.pill{display:inline-flex;border-radius:999px;padding:3px 9px;background:rgba(255,45,120,.12);color:#ff8cba;font-size:12px;font-weight:800}
.error{border-color:rgba(255,45,120,.35);color:#ffd7e7;line-height:1.7}
.empty-chart{display:flex;align-items:center;justify-content:center;height:430px;background:#fff;color:#777;border-radius:10px;font-weight:800}
@media(max-width:900px){.stat,.chart{grid-column:span 12}.top{align-items:flex-start;flex-direction:column}.google-chart,.empty-chart{height:360px}}
</style>
</head>
<body>
<div class="wrap">
  <div class="top">
    <div>
      <div class="brand">高屏祭總匯｜後台數據</div>
      <div class="label">使用 Google Charts 呈現註冊使用者性別與年齡統計</div>
    </div>
    <a class="btn" href="index.html">返回網站</a>
  </div>

  <?php if ($error): ?>
    <div class="card error"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
  <?php else: ?>
    <div class="grid">
      <div class="card stat"><div class="n"><?= $totalUsers ?></div><div class="label">註冊使用者總數</div></div>
      <div class="card stat"><div class="n"><?= array_sum($genderStats) ?></div><div class="label">已填性別資料</div></div>
      <div class="card stat"><div class="n"><?= array_sum($ageStats) ?></div><div class="label">已填年齡資料</div></div>

      <div class="card chart">
        <div class="title">性別比例圓餅圖</div>
        <?php if (array_sum($genderStats) > 0): ?>
          <div id="genderPieChart" class="google-chart"></div>
        <?php else: ?>
          <div class="empty-chart">尚無性別統計資料</div>
        <?php endif; ?>
      </div>

      <div class="card chart">
        <div class="title">年齡區間長條圖</div>
        <?php if (array_sum($ageStats) > 0): ?>
          <div id="ageBarChart" class="google-chart"></div>
        <?php else: ?>
          <div class="empty-chart">尚無年齡統計資料</div>
        <?php endif; ?>
      </div>

      <div class="card wide">
        <div class="title">最近註冊使用者</div>
        <table>
          <thead><tr><th>姓名</th><th>角色</th><th>性別</th><th>年齡</th><th>註冊時間</th></tr></thead>
          <tbody>
          <?php foreach ($recentUsers as $user): ?>
            <tr>
              <td><?= htmlspecialchars($user['name'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><span class="pill"><?= htmlspecialchars($roleLabels[$user['role']] ?? $user['role'], ENT_QUOTES, 'UTF-8') ?></span></td>
              <td><?= htmlspecialchars($genderLabels[$user['gender']] ?? $user['gender'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($ageLabels[$user['age_group']] ?? $user['age_group'], ENT_QUOTES, 'UTF-8') ?></td>
              <td><?= htmlspecialchars($user['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$recentUsers): ?><tr><td colspan="5" class="label">目前還沒有註冊資料。</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>

<?php if (!$error && (array_sum($genderStats) > 0 || array_sum($ageStats) > 0)): ?>
<script>
google.charts.load('current', {'packages':['corechart']});
google.charts.setOnLoadCallback(drawCharts);

const genderRows = <?= json_encode($genderRows, JSON_UNESCAPED_UNICODE) ?>;
const ageRows = <?= json_encode($ageRows, JSON_UNESCAPED_UNICODE) ?>;

function drawCharts(){
  if (document.getElementById('genderPieChart')) drawGenderPieChart();
  if (document.getElementById('ageBarChart')) drawAgeBarChart();
}

function drawGenderPieChart(){
  const data = google.visualization.arrayToDataTable(genderRows);
  const options = {
    title: '使用者性別比例',
    is3D: true,
    pieSliceText: 'percentage',
    legend: {position: 'right', textStyle: {fontSize: 16}},
    titleTextStyle: {fontSize: 22, bold: true},
    chartArea: {left: 30, top: 60, width: '82%', height: '78%'},
    colors: ['#e53919', '#039ec2'],
    slices: {
      0: {offset: 0.08},
      1: {offset: 0.08}
    },
    backgroundColor: '#ffffff'
  };
  const chart = new google.visualization.PieChart(document.getElementById('genderPieChart'));
  chart.draw(data, options);
}

function drawAgeBarChart(){
  const data = google.visualization.arrayToDataTable(ageRows);
  const options = {
    title: '使用者年齡區間分布',
    legend: {position: 'none'},
    titleTextStyle: {fontSize: 22, bold: true},
    chartArea: {left: 70, top: 60, width: '82%', height: '68%'},
    hAxis: {title: '年齡區間', textStyle: {fontSize: 13}},
    vAxis: {title: '人數', minValue: 0, format: '0'},
    backgroundColor: '#ffffff',
    bar: {groupWidth: '68%'}
  };
  const chart = new google.visualization.ColumnChart(document.getElementById('ageBarChart'));
  chart.draw(data, options);
}

window.addEventListener('resize', drawCharts);
</script>
<?php endif; ?>
</body>
</html>
