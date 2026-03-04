<?php
session_start();

// ローカル開発環境用のDB設定
$dsn = 'mysql:dbname=event_app;host=localhost;charset=utf8mb4';
$user = 'root';
$password = '';

try {
    $pdo = new PDO($dsn, $user, $password, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
} catch (PDOException $e) {
    exit("DB接続失敗: " . $e->getMessage());
}

// --- テーブル作成 ---
$pdo->query("CREATE TABLE IF NOT EXISTS admins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE,
    password VARCHAR(255)
)");
$pdo->query("CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) UNIQUE,
    password VARCHAR(255),
    name VARCHAR(100),
    profile TEXT
)");
$pdo->query("CREATE TABLE IF NOT EXISTS events (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100),
    detail TEXT,
    event_date DATE,
    location VARCHAR(100),
    time VARCHAR(50),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
$pdo->query("CREATE TABLE IF NOT EXISTS participants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    event_id INT,
    user_id INT,
    num_people INT,
    joined_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (event_id) REFERENCES events(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
)");

// --- ログアウト処理 ---
if (isset($_POST['logout'])) {
    session_destroy();
    header("Location: " . $_SERVER['PHP_SELF']);
    exit();
}

// --- ログイン処理 ---
$message = "";
if (isset($_POST['login'])) {
    $username = trim($_POST['username'] ?? "");
    $password_input = trim($_POST['password'] ?? "");
    $role = $_POST['role'] ?? "user";

    if ($role === "admin") {
        $stmt = $pdo->prepare("SELECT * FROM admins WHERE username = ?");
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE username = ?");
    }
    $stmt->execute([$username]);
    $userData = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($userData && password_verify($password_input, $userData['password'])) {
        $_SESSION['id'] = $userData['id'];
        $_SESSION['username'] = $userData['username'];
        $_SESSION['role'] = $role;
    } else {
        $message = "ログイン失敗しました。";
    }
}

// --- プロフィール更新（ユーザーのみ） ---
if (isset($_POST['update_profile']) && $_SESSION['role'] === "user") {
    $name = trim($_POST['name'] ?? "");
    $profile = trim($_POST['profile'] ?? "");
    $stmt = $pdo->prepare("UPDATE users SET name = :n, profile = :p WHERE id = :id");
    $stmt->execute([':n' => $name, ':p' => $profile, ':id' => $_SESSION['id']]);
    $message = "プロフィールを更新しました。";
}

// --- イベント作成（管理者のみ） ---
if (isset($_POST['create_event']) && $_SESSION['role'] === "admin") {
    $title = trim($_POST['title'] ?? "");
    $detail = trim($_POST['detail'] ?? "");
    $date = $_POST['event_date'] ?? "";
    $location = trim($_POST['location'] ?? "");
    $time = trim($_POST['time'] ?? "");

    if ($title !== "" && $detail !== "" && $date !== "" && $location !== "" && $time !== "") {
        $stmt = $pdo->prepare("INSERT INTO events (title, detail, event_date, location, time) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$title, $detail, $date, $location, $time]);
        $message = "イベントを作成しました。";
    } else {
        $message = "すべての項目を入力してください。";
    }
}

// --- イベント参加（ユーザーのみ） ---
if (isset($_POST['join_event']) && $_SESSION['role'] === "user") {
    $event_id = intval($_POST['event_id']);
    $num_people = intval($_POST['num_people']);

    $stmt = $pdo->prepare("SELECT * FROM participants WHERE event_id = ? AND user_id = ?");
    $stmt->execute([$event_id, $_SESSION['id']]);
    $exists = $stmt->fetch();

    if (!$exists && $num_people > 0) {
        $stmt = $pdo->prepare("INSERT INTO participants (event_id, user_id, num_people) VALUES (?, ?, ?)");
        $stmt->execute([$event_id, $_SESSION['id'], $num_people]);
        $message = "イベントに参加しました。";
    } else {
        $message = "すでに参加済み、または人数が無効です。";
    }
}

// --- イベント一覧取得 ---
$stmt = $pdo->query("SELECT id, title, event_date, location, time FROM events ORDER BY event_date ASC");
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>
<!DOCTYPE html>
<html lang="ja">
<head>
<meta charset="UTF-8">
<title>イベント管理アプリ</title>
<style>
body { font-family: Arial, sans-serif; margin: 20px; }
h1 { color: #333; }
form { margin: 10px 0; padding: 10px; border: 1px solid #ccc; background: #f9f9f9; }
input, textarea { margin: 5px 0; padding: 5px; }
button { padding: 5px 10px; }
.event { border: 1px solid #aaa; margin: 10px 0; padding: 10px; }
</style>
</head>
<body>
<h1>イベント管理アプリ</h1>
<?php if ($message) echo "<p style='color:green;'>$message</p>"; ?>

<?php
// --- サークルプロフィールページ表示 ---
if (isset($_GET['view_user'])) {
    $uid = intval($_GET['view_user']);
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$uid]);
    $userInfo = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($userInfo): ?>
        <h2>サークルプロフィール</h2>
        <p><strong>団体名:</strong> <?= htmlspecialchars($userInfo['name']) ?></p>
        <p><strong>紹介文:</strong><br><?= nl2br(htmlspecialchars($userInfo['profile'])) ?></p>

        <h3>参加表明イベント一覧</h3>
        <?php
        $stmt = $pdo->prepare("SELECT e.title, e.event_date, e.location, e.time 
                               FROM participants p 
                               JOIN events e ON p.event_id = e.id 
                               WHERE p.user_id = ?");
        $stmt->execute([$uid]);
        $joinedEvents = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($joinedEvents): ?>
            <ul>
            <?php foreach ($joinedEvents as $ev): ?>
                <li><?= htmlspecialchars($ev['title']) ?> (<?= $ev['event_date'] ?> @ <?= htmlspecialchars($ev['location']) ?> <?= htmlspecialchars($ev['time']) ?>)</li>
            <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p>まだイベントに参加していません。</p>
        <?php endif; ?>
        <p><a href="<?= $_SERVER['PHP_SELF'] ?>">← 戻る</a></p>
    <?php endif;
    exit;
}

// --- イベント詳細ページ ---
if (isset($_GET['event_id'])) {
    $eid = intval($_GET['event_id']);
    $stmt = $pdo->prepare("SELECT * FROM events WHERE id = ?");
    $stmt->execute([$eid]);
    $eventInfo = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($eventInfo): ?>
        <h2>イベント詳細</h2>
        <p><strong><?= htmlspecialchars($eventInfo['title']) ?></strong></p>
        <p><?= nl2br(htmlspecialchars($eventInfo['detail'])) ?></p>
        <p>日付: <?= $eventInfo['event_date'] ?> / 場所: <?= htmlspecialchars($eventInfo['location']) ?> / 時間: <?= htmlspecialchars($eventInfo['time']) ?></p>

        <h3>参加団体一覧</h3>
        <?php
        $stmt = $pdo->prepare("SELECT u.id, u.name, p.num_people 
                               FROM participants p 
                               JOIN users u ON p.user_id = u.id 
                               WHERE p.event_id = ?");
        $stmt->execute([$eid]);
        $participants = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if ($participants): ?>
            <ul>
            <?php foreach ($participants as $p): ?>
                <li>
                    <?= htmlspecialchars($p['name']) ?>（人数: <?= $p['num_people'] ?>）
                    [<a href="?view_user=<?= $p['id'] ?>">団体プロフィールを見る</a>]
                </li>
            <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p>まだ参加団体はありません。</p>
        <?php endif; ?>

        <p><a href="<?= $_SERVER['PHP_SELF'] ?>">← 戻る</a></p>
    <?php endif;
    exit;
}
?>

<?php if (!isset($_SESSION['id'])): ?>
    <!-- ログインフォーム -->
    <form method="post">
        <label>ユーザー名: <input type="text" name="username"></label><br>
        <label>パスワード: <input type="password" name="password"></label><br>
        <label>ログイン種別:
            <select name="role">
                <option value="user">ユーザー</option>
                <option value="admin">管理者</option>
            </select>
        </label><br>
        <button type="submit" name="login">ログイン</button>
    </form>
<?php else: ?>
    <p>ログイン中: <?= htmlspecialchars($_SESSION['username']) ?> (<?= $_SESSION['role'] ?>)</p>
    <form method="post"><button type="submit" name="logout">ログアウト</button></form>

    <?php if ($_SESSION['role'] === "user"): ?>
        <!-- プロフィール編集 -->
        <form method="post">
            <h3>プロフィール編集</h3>
            団体名: <input type="text" name="name"><br>
            <textarea name="profile" rows="3" cols="40" placeholder="紹介文を入力"></textarea><br>
            <button type="submit" name="update_profile">更新</button>
        </form>
        <p><a href="?view_user=<?= $_SESSION['id'] ?>">自分のプロフィールを見る</a></p>
    <?php endif; ?>

    <?php if ($_SESSION['role'] === "admin"): ?>
        <!-- イベント作成 -->
        <form method="post">
            <h3>イベント作成</h3>
            <input type="text" name="title" placeholder="イベント名"><br>
            <textarea name="detail" rows="3" cols="40" placeholder="イベントの詳細"></textarea><br>
            <input type="date" name="event_date"><br>
            <input type="text" name="location" placeholder="場所"><br>
            <input type="text" name="time" placeholder="時間"><br>
            <button type="submit" name="create_event">作成</button>
        </form>
    <?php endif; ?>

    <!-- イベント一覧 -->
    <h3>イベント一覧</h3>
    <?php foreach ($events as $event): ?>
        <div class="event">
            <strong><?= htmlspecialchars($event['title']) ?></strong><br>
            日付: <?= $event['event_date'] ?> / 場所: <?= htmlspecialchars($event['location']) ?> / 時間: <?= htmlspecialchars($event['time']) ?><br>
            <a href="?event_id=<?= $event['id'] ?>">詳細を見る</a><br>

            <?php if ($_SESSION['role'] === "user"): ?>
                <?php
                $stmt = $pdo->prepare("SELECT * FROM participants WHERE event_id = ? AND user_id = ?");
                $stmt->execute([$event['id'], $_SESSION['id']]);
                $joined = $stmt->fetch();
                ?>
                <?php if ($joined): ?>
                    <p style="color:blue;">参加済み（人数: <?= $joined['num_people'] ?>）</p>
                <?php else: ?>
                    <form method="post">
                        <input type="hidden" name="event_id" value="<?= $event['id'] ?>">
                        <input type="number" name="num_people" min="1" placeholder="人数">
                        <button type="submit" name="join_event">参加する</button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    <?php endforeach; ?>

<?php endif; ?>
</body>
</html>
