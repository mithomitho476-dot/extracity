<?php
session_start();

define('DB_HOST', '51.68.107.75');
define('DB_NAME', 's237416_ZIGA');
define('DB_USER', 'u237416_XcKuMSwwSw');
define('DB_PASS', 'MOG=3rA7FZqxAWIpY0.EV.mo');

$conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, 3306);
if ($conn->connect_error) {
    $fatal = 'فشل الاتصال بقاعدة البيانات: ' . $conn->connect_error;
    $conn = null;
}

$player = null;
$loginError = '';

function wp_hash($pwd) {
    return strtolower(hash('whirlpool', $pwd));
}

function skin_sprite_css($id) {
    $col = $id % 16;
    $row = (int)floor($id / 16);
    return 'background-position: -' . ($col * 96) . 'px -' . ($row * 250) . 'px;';
}

if ($conn) {
    $action = isset($_POST['action']) ? $_POST['action'] : '';

    if ($action === 'login' && !empty($_POST['user']) && isset($_POST['pass'])) {
        $stmt = $conn->prepare("SELECT * FROM users WHERE username = ? LIMIT 1");
        $u = trim($_POST['user']);
        $stmt->bind_param('s', $u);
        $stmt->execute();
        $res = $stmt->get_result();
        $row = $res->fetch_assoc();

        if ($row && strtolower($row['password']) === wp_hash($_POST['pass'])) {
            $_SESSION['username'] = $row['username'];
            $_SESSION['uid'] = $row['uid'];
        } else {
            $loginError = '❌ اسم المستخدم أو كلمة المرور غير صحيحة.';
        }
        $stmt->close();
    }

    if ($action === 'logout') {
        session_destroy();
        header('Location: profil.php');
        exit;
    }

    if (isset($_SESSION['username'])) {
        $stmt = $conn->prepare("SELECT username, uid, cash, bank, hours, minutes, health, armor, adminlevel, locked, skin FROM users WHERE username = ? LIMIT 1");
        $stmt->bind_param('s', $_SESSION['username']);
        $stmt->execute();
        $player = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($player) {
            $stmt = $conn->prepare("SELECT COUNT(*) AS cnt FROM vehicles WHERE ownerid = ?");
            $stmt->bind_param('i', $player['uid']);
            $stmt->execute();
            $player['cars'] = (int)$stmt->get_result()->fetch_assoc()['cnt'];
            $stmt->close();
        }
    }

    $WEPS = [
        'ديزرت إيغل'   => '24:2',
        'مسدس 9mm'     => '22:2',
        'شوزن'         => '25:3',
        'شوزن مقطع'    => '26:3',
        'أوزي'         => '28:4',
        'MP5'          => '29:4',
        'AK-47'        => '30:5',
        'M4'           => '31:5',
        'قناص'         => '34:6',
        'RPG'          => '35:7',
        'قنبلة'        => '16:8',
        'بات'          => '5:1',
        'كاتانا'       => '8:1',
        'باراشوت'      => '46:10',
        'نظارة ليل'    => '45:12',
    ];

    $ADMIN_PANEL_USERS = ['Obida_Bosag'];
    $adminMsg = '';
    if ($player && in_array($player['username'], $ADMIN_PANEL_USERS, true)) {
        $act = isset($_POST['action']) ? $_POST['action'] : '';

        if ($act === 'ban' && !empty($_POST['b_user'])) {
            $uname = trim($_POST['b_user']);
            $reason = trim($_POST['b_reason']) !== '' ? trim($_POST['b_reason']) : 'بدون سبب';
            $perm = isset($_POST['b_perm']) ? 1 : 0;

            $stmt = $conn->prepare("SELECT uid, ip FROM users WHERE username = ? LIMIT 1");
            $stmt->bind_param('s', $uname);
            $stmt->execute();
            $r = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$r) {
                $adminMsg = '⚠️ اللاعب "' . $uname . '" غير موجود.';
            } else {
                $stmt = $conn->prepare("INSERT INTO bans VALUES(null, ?, ?, ?, NOW(), ?, ?)");
                $stmt->bind_param('ssssi', $uname, $r['ip'], $player['username'], $reason, $perm);
                $stmt->execute();
                $stmt->close();

                $desc = sprintf('%s (IP: %s) تم بانه بواسطة %s، السبب: %s', $uname, $r['ip'], $player['username'], $reason);
                $stmt = $conn->prepare("INSERT INTO log_bans VALUES(null, ?, NOW(), ?)");
                $stmt->bind_param('is', $r['uid'], $desc);
                $stmt->execute();
                $stmt->close();

                $stmt = $conn->prepare("UPDATE users SET locked = 1 WHERE uid = ?");
                $stmt->bind_param('i', $r['uid']);
                $stmt->execute();
                $stmt->close();

                $adminMsg = '✅ تم بان اللاعب ' . $uname;
            }
        }

        if ($act === 'unban' && !empty($_POST['u_user'])) {
            $uname = trim($_POST['u_user']);

            $stmt = $conn->prepare("DELETE FROM bans WHERE username = ?");
            $stmt->bind_param('s', $uname);
            $stmt->execute();
            $aff = $stmt->affected_rows;
            $stmt->close();

            $stmt = $conn->prepare("UPDATE users SET locked = 0 WHERE username = ?");
            $stmt->bind_param('s', $uname);
            $stmt->execute();
            $stmt->close();

            $adminMsg = $aff > 0
                ? '✅ تم رفع البان عن ' . $uname . ' (' . $aff . ' سجل).'
                : 'ℹ️ ما لقيت سجل بان لـ ' . $uname . ' بس فكيت الحساب على أي حال.';
        }

        if ($act === 'givewep' && !empty($_POST['w_user']) && !empty($_POST['w_wep'])) {
            $uname = trim($_POST['w_user']);
            [$wid, $slot] = explode(':', (string)$_POST['w_wep']);
            $wid = (int)$wid;
            $slot = (int)$slot;
            $ammo = max(1, (int)$_POST['w_ammo']);

            $stmt = $conn->prepare("SELECT uid FROM users WHERE username = ? LIMIT 1");
            $stmt->bind_param('s', $uname);
            $stmt->execute();
            $r = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$r) {
                $adminMsg = '⚠️ اللاعب "' . $uname . '" غير موجود.';
            } else {
                $sql = "UPDATE users SET `weapon_" . $slot . "` = ?, `ammo_" . $slot . "` = ? WHERE uid = ?";
                $stmt = $conn->prepare($sql);
                $stmt->bind_param('iii', $wid, $ammo, $r['uid']);
                $stmt->execute();
                $stmt->close();

                $desc = sprintf('%s أُعطي سلاح (id=%d, slot=%d, ammo=%d) بواسطة %s', $uname, $wid, $slot, $ammo, $player['username']);
                $stmt = $conn->prepare("INSERT INTO log_admin VALUES(null, NOW(), ?)");
                $stmt->bind_param('s', $desc);
                $stmt->execute();
                $stmt->close();

                $adminMsg = '✅ تم إعطاء ' . $uname . ' سلاح كلاص 💥';
            }
        }
    }

    $conn->close();
}
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Extra City S3 | بروفايل</title>
<style>
* { box-sizing: border-box; margin: 0; padding: 0; }
body {
  font-family: "Segoe UI", Tahoma, Arial, sans-serif;
  min-height: 100vh;
  overflow: hidden;
  display: flex;
  align-items: center;
  justify-content: center;
  background: #0b0b1a;
}
.screen { position: relative; z-index: 2; display: none; width: min(410px, 92vw); }
.screen.active { display: block; animation: pop .5s cubic-bezier(.2,1.4,.4,1); }
@keyframes pop { from { opacity: 0; transform: translateY(18px) scale(.97); } }
.card {
  position: relative;
  background: rgba(14, 12, 32, .94);
  border: 1px solid rgba(255, 210, 63, .4);
  border-radius: 20px;
  padding: 34px 28px 26px;
  box-shadow: 0 24px 60px rgba(0,0,0,.6), 0 0 40px rgba(255,157,0,.15);
}
.card::before {
  content: "";
  position: absolute;
  inset: -1px;
  border-radius: 20px;
  padding: 1px;
  background: linear-gradient(135deg, rgba(255,210,63,.7), rgba(0,229,255,.25), rgba(255,157,0,.6));
  -webkit-mask: linear-gradient(#fff 0 0) content-box, linear-gradient(#fff 0 0);
  -webkit-mask-composite: xor;
  mask-composite: exclude;
  pointer-events: none;
}
.logo {
  width: 74px; height: 74px;
  margin: 0 auto 16px;
  border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: 34px;
  background: linear-gradient(135deg, #ffd23f, #ff9d00);
  border: 3px solid rgba(255,255,255,.85);
  box-shadow: 0 0 24px rgba(255,168,0,.5);
}
h1 { font-size: 24px; font-weight: 900; color: #fff; text-align: center; }
.sub { color: #c9c6d9; font-size: 13px; text-align: center; margin: 6px 0 20px; }
.field { position: relative; margin-bottom: 12px; }
.field svg {
  position: absolute;
  top: 50%; right: 14px;
  transform: translateY(-50%);
  width: 18px; height: 18px;
  stroke: #ffd23f;
  pointer-events: none;
}
.field input {
  width: 100%;
  padding: 13px 44px 13px 42px;
  border-radius: 12px;
  border: 1.5px solid rgba(255,210,63,.35);
  background: rgba(8,7,20,.6);
  color: #fff;
  font-size: 15px;
  outline: none;
}
.field input::placeholder { color: #7d7599; }
.field input:focus { border-color: #ff9d00; box-shadow: 0 0 0 3px rgba(255,168,0,.25); }
.eye {
  position: absolute;
  top: 50%; left: 8px;
  transform: translateY(-50%);
  background: none; border: none;
  cursor: pointer; padding: 8px;
}
.eye svg { position: static; width: 19px; height: 19px; transform: none; stroke: #ffd23f; }
.btn {
  width: 100%;
  padding: 14px;
  border: none;
  border-radius: 12px;
  font-size: 16px;
  font-weight: 900;
  color: #17120a;
  background: linear-gradient(90deg, #ffd23f, #ff9d00);
  cursor: pointer;
  box-shadow: 0 10px 26px rgba(255,140,0,.45);
  margin-top: 6px;
}
.btn:hover { filter: brightness(1.1); }
.error {
  background: rgba(255,60,60,.12);
  border: 1px solid #ff5d5d;
  color: #ff8c8c;
  padding: 11px 14px;
  border-radius: 12px;
  font-size: 13.5px;
  margin-bottom: 12px;
}
.badge {
  display: inline-block;
  width: 100%;
  margin-top: 12px;
  padding: 8px;
  border-radius: 30px;
  font-size: 13px;
  font-weight: 700;
  text-align: center;
}
.badge.ok { background: rgba(46,204,113,.15); color: #4adc86; border: 1px solid #2ecc71; }
.badge.no { background: rgba(255,93,93,.12); color: #ff8c8c; border: 1px solid #ff5d5d; }
.dash-guy {
  width: 96px;
  height: 250px;
  display: block;
  margin: 0 auto;
  background-image: url('skins.png');
  background-repeat: no-repeat;
  background-size: 1536px 5000px;
  filter: drop-shadow(0 0 18px rgba(255,210,63,.35));
}
.bars { display: flex; flex-direction: column; gap: 8px; margin: 0 0 14px; }
.bar {
  display: flex;
  align-items: center;
  gap: 10px;
  background: rgba(255,255,255,.05);
  border-radius: 30px;
  padding: 6px 14px 6px 6px;
  border: 1px solid rgba(255,255,255,.08);
}
.bar-ico { font-size: 15px; width: 22px; text-align: center; }
.bar-track {
  flex: 1;
  height: 14px;
  background: rgba(0,0,0,.55);
  border-radius: 20px;
  overflow: hidden;
  border: 1px solid rgba(255,255,255,.12);
}
.bar-fill {
  height: 100%;
  width: 100%;
  border-radius: 20px;
  transition: width .8s ease;
}
.bar.hp .bar-fill { background: linear-gradient(90deg, #d92734, #ff5d5d); box-shadow: 0 0 10px rgba(255,70,70,.55); }
.bar.armor .bar-fill { background: linear-gradient(90deg, #2b6cff, #6fb1ff); box-shadow: 0 0 10px rgba(80,140,255,.55); }
.bar-txt { font-size: 13px; font-weight: 700; min-width: 44px; text-align: center; color: #fff; }
.grid { display: grid; grid-template-columns: repeat(2, 1fr); gap: 10px; margin-top: 16px; }
.tile {
  background: rgba(255,255,255,.04);
  border: 1px solid rgba(255,210,63,.22);
  border-radius: 12px;
  padding: 14px 10px;
  text-align: center;
}
.tile .lbl { font-size: 12px; color: #c9c6d9; }
.tile .val { font-size: 18px; font-weight: 800; margin-top: 4px; color: #fff; }
.admin-fab {
  position: fixed;
  left: 16px;
  top: 50%;
  transform: translateY(-50%);
  width: 54px; height: 54px;
  border: none;
  border-radius: 50%;
  font-size: 25px;
  cursor: pointer;
  z-index: 60;
  background: linear-gradient(135deg, #ffd23f, #ff9d00);
  box-shadow: 0 10px 28px rgba(0,0,0,.55), 0 0 22px rgba(255,168,0,.5);
  transition: transform .2s ease, box-shadow .2s ease;
}
.admin-fab:hover { transform: translateY(-50%) scale(1.08); }
.admin-panel {
  position: fixed;
  left: 0; top: 0; bottom: 0;
  width: min(330px, 92vw);
  z-index: 70;
  background: rgba(10, 9, 24, .98);
  border-right: 1px solid rgba(255,210,63,.5);
  box-shadow: 0 0 40px rgba(0,0,0,.7);
  transform: translateX(-100%);
  transition: transform .35s cubic-bezier(.2,.9,.3,1);
  overflow-y: auto;
  padding: 20px;
  display: flex;
  flex-direction: column;
  gap: 16px;
}
.admin-panel.open { transform: translateX(0); }
.admin-head {
  display: flex;
  align-items: center;
  justify-content: space-between;
  font-size: 19px;
  font-weight: 900;
  color: #ffd23f;
}
.admin-close {
  background: none;
  border: 1px solid rgba(255,255,255,.2);
  color: #fff;
  border-radius: 50%;
  width: 34px; height: 34px;
  font-size: 15px;
  cursor: pointer;
}
.admin-section {
  background: rgba(255,255,255,.04);
  border: 1px solid rgba(255,210,63,.22);
  border-radius: 14px;
  padding: 14px;
}
.admin-section h3 { font-size: 14.5px; color: #ffd23f; margin-bottom: 10px; }
.admin-panel label { font-size: 12.5px; color: #c9c6d9; display: block; margin: 8px 0 4px; }
.minput {
  width: 100%;
  padding: 10px 12px;
  border-radius: 10px;
  border: 1.5px solid rgba(255,210,63,.3);
  background: rgba(8,7,20,.7);
  color: #fff;
  font-size: 14px;
  outline: none;
}
.minput:focus { border-color: #ff9d00; box-shadow: 0 0 0 3px rgba(255,168,0,.25); }
select.minput option { background: #15122e; color: #fff; }
.mbtn {
  width: 100%;
  margin-top: 10px;
  padding: 11px;
  border: none;
  border-radius: 10px;
  font-size: 14.5px;
  font-weight: 800;
  color: #17120a;
  background: linear-gradient(90deg, #ffd23f, #ff9d00);
  cursor: pointer;
}
.mbtn.danger { background: linear-gradient(90deg, #d92734, #ff5d5d); color: #fff; }
.mbtn:hover { filter: brightness(1.1); }
.mrow { display: flex; align-items: center; gap: 8px; margin-top: 8px; font-size: 13px; color: #e7e3f5; }
.mrow input[type=checkbox] { width: 16px; height: 16px; accent-color: #ffd23f; }
.am { margin-top: 12px; padding: 11px 13px; border-radius: 11px; font-size: 13.5px; font-weight: 700; text-align: center; }
.am.ok { background: rgba(46,204,113,.14); color: #4adc86; border: 1px solid #2ecc71; }
.am.err { background: rgba(255,93,93,.12); color: #ff8c8c; border: 1px solid #ff5d5d; }
</style>
</head>
<body>

<!-- ===== LOGIN ===== -->
<div id="loginScreen" class="screen <?php echo $player ? '' : 'active'; ?>">
  <div class="card">
    <div class="logo">🚘</div>
    <h1>Extra City S3</h1>
    <p class="sub">سجل دخول بحسابك لبدء اللعب</p>

    <?php if ($loginError): ?>
      <div class="error"><?php echo htmlspecialchars($loginError); ?></div>
    <?php elseif (isset($fatal)): ?>
      <div class="error"><?php echo htmlspecialchars($fatal); ?></div>
    <?php endif; ?>

    <form method="POST" autocomplete="off">
      <input type="hidden" name="action" value="login">
      <div class="field">
        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>
        </svg>
        <input name="user" type="text" placeholder="اسم المستخدم" required>
      </div>
      <div class="field">
        <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
          <rect x="3" y="11" width="18" height="11" rx="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>
        </svg>
        <input id="pass" name="pass" type="password" placeholder="كلمة المرور" required>
        <button class="eye" type="button" onclick="togglePass()" title="إظهار/إخفاء">
          <svg viewBox="0 0 24 24" fill="none" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/>
          </svg>
        </button>
      </div>
      <button class="btn" type="submit">تسجيل الدخول</button>
    </form>
  </div>
</div>

<!-- ===== DASHBOARD / PROFILE ===== -->
<?php if ($player): ?>
<?php
  $hp = max(0, min(100, (float)$player['health']));
  $arm = max(0, min(100, (float)$player['armor']));
  $wl = (int)$player['locked'] === 0;
  $skinId = (int)$player['skin'];
?>
<div id="dashScreen" class="screen active">
  <div class="card" style="padding-top:20px">
    <div style="position:relative; width:96px; height:250px; margin:0 auto 8px;">
      <div class="dash-guy" style="<?php echo skin_sprite_css($skinId); ?>"></div>
    </div>
    <p class="sub" style="margin:0 0 14px">السكين: <?php echo $skinId; ?></p>

    <div class="bars">
      <div class="bar hp">
        <span class="bar-ico">❤️</span>
        <div class="bar-track"><div class="bar-fill" style="width:<?php echo $hp; ?>%"></div></div>
        <span class="bar-txt"><?php echo number_format($hp, 0); ?>%</span>
      </div>
      <div class="bar armor">
        <span class="bar-ico">🛡️</span>
        <div class="bar-track"><div class="bar-fill" style="width:<?php echo $arm; ?>%"></div></div>
        <span class="bar-txt"><?php echo number_format($arm, 0); ?>%</span>
      </div>
    </div>

    <h1>👤 <?php echo htmlspecialchars($player['username']); ?></h1>
    <div class="badge <?php echo $wl ? 'ok' : 'no'; ?>"><?php echo $wl ? '✅ وايت ليست' : '❌ محظور'; ?></div>

    <div class="grid">
      <div class="tile"><div class="lbl">UID</div><div class="val"><?php echo $player['uid']; ?></div></div>
      <div class="tile"><div class="lbl">Cash</div><div class="val">$<?php echo number_format($player['cash']); ?></div></div>
      <div class="tile"><div class="lbl">Bank</div><div class="val">$<?php echo number_format($player['bank']); ?></div></div>
      <div class="tile"><div class="lbl">سيارات</div><div class="val"><?php echo $player['cars']; ?> 🚗</div></div>
      <div class="tile"><div class="lbl">ساعات اللعب</div><div class="val"><?php echo $player['hours']; ?> h</div></div>
      <div class="tile"><div class="lbl">الأدمن</div><div class="val"><?php echo $player['adminlevel'] > 0 ? '🎖️ ' . $player['adminlevel'] : 'لا'; ?></div></div>
    </div>

    <form method="POST" style="margin-top:16px">
      <input type="hidden" name="action" value="logout">
      <button class="btn" type="submit">تسجيل الخروج</button>
    </form>
  </div>
</div>
<?php endif; ?>

<?php if ($player && in_array($player['username'], $ADMIN_PANEL_USERS, true)): ?>
<button id="adminBtn" class="admin-fab" onclick="toggleAdmin()" title="لوحة الأدمن">👑</button>

<aside id="adminPanel" class="admin-panel <?php echo $adminMsg !== '' ? 'open' : ''; ?>">
  <div class="admin-head">
    <span>👑 لوحة الأدمن</span>
    <button class="admin-close" onclick="toggleAdmin()">✕</button>
  </div>

  <?php if ($adminMsg !== ''): ?>
    <div class="am <?php echo strpos($adminMsg, '⚠') === false ? 'ok' : 'err'; ?>"><?php echo htmlspecialchars($adminMsg); ?></div>
  <?php endif; ?>

  <div class="admin-section">
    <h3>🚫 بان لاعب</h3>
    <form method="POST">
      <input type="hidden" name="action" value="ban">
      <label>اسم اللاعب</label>
      <input class="minput" name="b_user" required placeholder="مثال: Ahmed_01">
      <label>السبب</label>
      <input class="minput" name="b_reason" placeholder="مثال: DM / غش">
      <div class="mrow"><input type="checkbox" name="b_perm" id="b_perm" checked><label for="b_perm" style="margin:0">بان دائم</label></div>
      <button class="mbtn danger" type="submit">بان الآن</button>
    </form>
  </div>

  <div class="admin-section">
    <h3>✅ فك البان</h3>
    <form method="POST">
      <input type="hidden" name="action" value="unban">
      <label>اسم اللاعب</label>
      <input class="minput" name="u_user" required placeholder="مثال: Ahmed_01">
      <button class="mbtn" type="submit">فك البان</button>
    </form>
  </div>

  <div class="admin-section">
    <h3>🔫 إعطاء سلاح</h3>
    <form method="POST">
      <input type="hidden" name="action" value="givewep">
      <label>اسم اللاعب</label>
      <input class="minput" name="w_user" required placeholder="مثال: Ahmed_01">
      <label>السلاح</label>
      <select class="minput" name="w_wep" required>
        <?php foreach ($WEPS as $name => $val): ?>
          <option value="<?php echo $val; ?>"><?php echo $name; ?></option>
        <?php endforeach; ?>
      </select>
      <label>عدد الذخيرة</label>
      <input class="minput" name="w_ammo" type="number" min="1" value="100" required>
      <button class="mbtn" type="submit">إعطاء 💥</button>
    </form>
  </div>
</aside>
<?php endif; ?>

<script>
function togglePass() {
  const p = document.getElementById('pass');
  p.type = p.type === 'password' ? 'text' : 'password';
}
function toggleAdmin() {
  document.getElementById('adminPanel').classList.toggle('open');
}
</script>
</body>
</html>