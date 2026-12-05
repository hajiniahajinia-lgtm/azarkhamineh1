<?php
session_start();
require_once __DIR__ . '/db.php';

if (($_SESSION['role'] ?? '') !== 'admin') {
    header('Location: login.php');
    exit;
}
if (empty($_SESSION['project_manager_csrf'])) {
    $_SESSION['project_manager_csrf'] = bin2hex(random_bytes(32));
}
$csrf = $_SESSION['project_manager_csrf'];
$notice = '';
$error = '';
$uploadDir = __DIR__ . '/uploads/';
$allowedMimes = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'];

function projectEscape($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}
function projectSaveImage($file, $uploadDir, $allowedMimes) {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'] ?? '')) {
        throw new RuntimeException('بارگذاری تصویر با خطا روبه‌رو شد.');
    }
    if ((int)($file['size'] ?? 0) < 1 || (int)$file['size'] > 5 * 1024 * 1024) {
        throw new RuntimeException('حجم تصویر باید حداکثر ۵ مگابایت باشد.');
    }
    $info = @getimagesize($file['tmp_name']);
    $mime = is_array($info) ? ($info['mime'] ?? '') : '';
    if (!isset($allowedMimes[$mime])) {
        throw new RuntimeException('فقط تصویر معتبر JPG، PNG، WEBP یا GIF پذیرفته می‌شود.');
    }
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        throw new RuntimeException('پوشه تصاویر در دسترس نیست.');
    }
    if (!is_writable($uploadDir)) {
        throw new RuntimeException('امکان ذخیره تصویر وجود ندارد.');
    }
    $filename = 'project_' . bin2hex(random_bytes(16)) . '.' . $allowedMimes[$mime];
    if (!move_uploaded_file($file['tmp_name'], $uploadDir . $filename)) {
        throw new RuntimeException('ذخیره تصویر انجام نشد.');
    }
    return $filename;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($csrf, (string)($_POST['csrf_token'] ?? ''))) {
        $error = 'درخواست معتبر نیست؛ صفحه را تازه‌سازی کنید.';
    } else {
        $action = (string)($_POST['action'] ?? '');
        $id = filter_var($_POST['project_id'] ?? 0, FILTER_VALIDATE_INT);
        try {
            if ($action === 'delete' && $id > 0) {
                $stmt = $conn->prepare('DELETE FROM projects WHERE id=?');
                if (!$stmt) throw new RuntimeException('آماده‌سازی حذف پروژه انجام نشد.');
                $stmt->bind_param('i', $id);
                if (!$stmt->execute() || $stmt->affected_rows !== 1) throw new RuntimeException('پروژه پیدا نشد یا حذف نشد.');
                $stmt->close();
                // Keep the uploaded image on disk; deletion here only removes the project record.
                $notice = 'پروژه حذف شد. فایل تصویر برای جلوگیری از حذف ناخواسته باقی ماند.';
            } elseif ($action === 'save') {
                $title = trim((string)($_POST['title'] ?? ''));
                $description = trim((string)($_POST['description'] ?? ''));
                if ($title === '' || function_exists('mb_strlen') && mb_strlen($title, 'UTF-8') > 255) {
                    throw new RuntimeException('عنوان پروژه الزامی است و نباید بیش از ۲۵۵ نویسه باشد.');
                }
                if (function_exists('mb_strlen') && mb_strlen($description, 'UTF-8') > 12000) {
                    throw new RuntimeException('توضیحات پروژه بیش از حد طولانی است.');
                }
                $newImage = '';
                if (isset($_FILES['image']) && ($_FILES['image']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                    $newImage = projectSaveImage($_FILES['image'], $uploadDir, $allowedMimes);
                }
                if ($id && $id > 0) {
                    if ($newImage !== '') {
                        $stmt = $conn->prepare('UPDATE projects SET title=?, description=?, image=? WHERE id=?');
                        if (!$stmt) throw new RuntimeException('آماده‌سازی ویرایش پروژه انجام نشد.');
                        $stmt->bind_param('sssi', $title, $description, $newImage, $id);
                    } else {
                        $stmt = $conn->prepare('UPDATE projects SET title=?, description=? WHERE id=?');
                        if (!$stmt) throw new RuntimeException('آماده‌سازی ویرایش پروژه انجام نشد.');
                        $stmt->bind_param('ssi', $title, $description, $id);
                    }
                    if (!$stmt->execute()) throw new RuntimeException('ذخیره تغییرات پروژه انجام نشد.');
                    $stmt->close();
                    $notice = 'تغییرات پروژه ذخیره شد.';
                } else {
                    $stmt = $conn->prepare('INSERT INTO projects (title, description, image) VALUES (?, ?, ?)');
                    if (!$stmt) throw new RuntimeException('آماده‌سازی ثبت پروژه انجام نشد.');
                    $stmt->bind_param('sss', $title, $description, $newImage);
                    if (!$stmt->execute()) throw new RuntimeException('ثبت پروژه انجام نشد.');
                    $stmt->close();
                    $notice = 'پروژه جدید ثبت شد.';
                }
                if ($newImage !== '') $_SESSION['project_manager_last_upload'] = $newImage;
            } else {
                throw new RuntimeException('عملیات درخواستی معتبر نیست.');
            }
            $_SESSION['project_manager_csrf'] = bin2hex(random_bytes(32));
            $csrf = $_SESSION['project_manager_csrf'];
        } catch (Throwable $ex) {
            $error = $ex instanceof RuntimeException ? $ex->getMessage() : 'عملیات انجام نشد.';
            error_log('project_manager: ' . $ex->getMessage());
        }
    }
}

$editId = filter_input(INPUT_GET, 'edit', FILTER_VALIDATE_INT);
$editing = null;
if ($editId && $editId > 0) {
    $stmt = $conn->prepare('SELECT id,title,description,image FROM projects WHERE id=? LIMIT 1');
    if ($stmt) {
        $stmt->bind_param('i', $editId);
        $stmt->execute();
        $editing = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}
$projects = $conn->query('SELECT id,title,description,image,created_at FROM projects ORDER BY id DESC LIMIT 200');
if (!$projects) {
    http_response_code(500);
    exit('دریافت فهرست پروژه‌ها با خطا روبه‌رو شد.');
}
?>
<!doctype html>
<html lang="fa" dir="rtl">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>مدیریت پروژه‌ها | آذر خمینه</title>
<style>
*{box-sizing:border-box}body{margin:0;padding:12px;background:#dceeff;color:#263746;font:14px Tahoma,Arial;line-height:1.9}
.wrap{max-width:1100px;margin:18px auto}.panel{background:#ffe6f0;border:1px solid #efcada;border-radius:14px;padding:16px;margin-bottom:14px}
h1{margin:0 0 12px;color:#75445b;font-size:22px}.top{display:flex;gap:8px;flex-wrap:wrap}.top a,.action{display:inline-block;padding:8px 12px;border-radius:8px;background:#315879;color:#fff;text-decoration:none;border:0;font:inherit;cursor:pointer}
label{display:block;margin:10px 0 5px}input[type=text],textarea,input[type=file]{width:100%;padding:10px;border:1px solid #d7b6c5;border-radius:8px;font:inherit;background:#fff}textarea{min-height:120px;resize:vertical}
.notice,.error{padding:10px;background:#fff;border-radius:8px;margin:10px 0}.error{color:#9b2434}
.grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:12px}.project{background:#fff;border:1px solid #e7d5de;border-radius:12px;padding:12px;min-width:0}.project img{display:block;max-width:100%;max-height:180px;object-fit:contain;margin:8px auto}.muted{font-size:12px;color:#647586;overflow-wrap:anywhere}.project-actions{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.project-actions a{padding:6px 10px;border-radius:7px;background:#527fa4;color:white;text-decoration:none}.danger{background:#9b3547!important}.empty{text-align:center;background:#fff;padding:24px;border-radius:10px;color:#647586}
@media(max-width:520px){body{padding:8px}.wrap{margin:8px auto}.panel{padding:12px}h1{font-size:19px}}
</style></head>
<body><main class="wrap">
<section class="panel"><h1>مدیریت پروژه‌ها</h1><div class="top"><a href="dashboard.php">بازگشت به داشبورد</a><a href="index.php#projects" target="_blank" rel="noopener">مشاهده پروژه‌ها در سایت</a></div>
<?php if ($notice !== ''): ?><p class="notice"><?=projectEscape($notice)?></p><?php endif; ?>
<?php if ($error !== ''): ?><p class="error"><?=projectEscape($error)?></p><?php endif; ?>
</section>
<section class="panel"><h2><?= $editing ? 'ویرایش پروژه' : 'افزودن پروژه جدید' ?></h2>
<form method="post" enctype="multipart/form-data"><input type="hidden" name="csrf_token" value="<?=projectEscape($csrf)?>"><input type="hidden" name="action" value="save"><input type="hidden" name="project_id" value="<?= $editing ? (int)$editing['id'] : 0 ?>">
<label for="title">عنوان پروژه</label><input id="title" type="text" name="title" maxlength="255" required value="<?=projectEscape($editing['title'] ?? '')?>">
<label for="description">توضیحات</label><textarea id="description" name="description" maxlength="12000"><?=projectEscape($editing['description'] ?? '')?></textarea>
<?php if (!empty($editing['image']) && is_file($uploadDir . basename($editing['image']))): ?><p>تصویر فعلی:</p><img src="uploads/<?=rawurlencode(basename($editing['image']))?>" alt="تصویر پروژه" style="max-width:220px;max-height:160px"><?php endif; ?>
<label for="image">تصویر پروژه (JPG، PNG، WEBP یا GIF؛ حداکثر ۵ مگابایت)</label><input id="image" type="file" name="image" accept="image/jpeg,image/png,image/webp,image/gif">
<div class="top" style="margin-top:12px"><button class="action" type="submit">ذخیره پروژه</button><?php if ($editing): ?><a href="project_manager.php">لغو ویرایش</a><?php endif; ?></div></form>
</section>
<section class="panel"><h2>پروژه‌های ثبت‌شده</h2>
<?php if ($projects->num_rows): ?><div class="grid"><?php while($project=$projects->fetch_assoc()): ?><article class="project"><strong><?=projectEscape($project['title'])?></strong><p><?=nl2br(projectEscape($project['description']))?></p><?php if (!empty($project['image']) && is_file($uploadDir . basename($project['image']))): ?><img src="uploads/<?=rawurlencode(basename($project['image']))?>" alt="<?=projectEscape($project['title'])?>"><?php else: ?><p class="muted">تصویری ثبت نشده است.</p><?php endif; ?><div class="muted">شناسه: <?= (int)$project['id'] ?> | ثبت: <?=projectEscape($project['created_at'])?></div><div class="project-actions"><a href="project_manager.php?edit=<?=(int)$project['id']?>">ویرایش</a><form method="post" onsubmit="return confirm('این پروژه از فهرست سایت حذف شود؟ فایل تصویر آن باقی می‌ماند.')" style="display:inline"><input type="hidden" name="csrf_token" value="<?=projectEscape($csrf)?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="project_id" value="<?=(int)$project['id']?>"><button class="action danger" type="submit">حذف پروژه</button></form></div></article><?php endwhile; ?></div><?php else: ?><div class="empty">هنوز پروژه‌ای ثبت نشده است.</div><?php endif; ?>
</section></main><script src="assets/js/site-locale.js?v=1"></script>
</body></html>