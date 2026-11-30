<?php
session_start();

if (!isset($_SESSION['form_token'])) {
    $_SESSION['form_token'] = bin2hex(random_bytes(32));
}

$configFile = __DIR__ . '/config.local.php';

if (!is_file($configFile)) {
    exit('Create config.local.php in this folder with your MySQL connection settings.');
}

$config = require $configFile;
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(
        $config['host'],
        $config['username'],
        $config['password'],
        $config['database']
    );
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $exception) {
    http_response_code(500);
    exit('Check that MySQL is running and config.local.php has the correct settings.');
}

function e($value)
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

$fields = [
    'FullName' => ['Name', 50],
    'Birthdate' => ['Date of Birth', 25],
    'FavoriteColor' => ['Favorite Color', 50],
    'FavoritePlace' => ['Favorite Place To Visit', 50],
    'Nickname' => ['Nickname', 25],
];

$form = array_fill_keys(array_keys($fields), '');
$userNo = 0;
$editing = false;
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $token = $_POST['form_token'] ?? '';

    if (!is_string($token) || !hash_equals($_SESSION['form_token'], $token)) {
        http_response_code(403);
        exit('Reload the page and submit the form again.');
    }

    $action = $_POST['action'] ?? '';
    $userNo = filter_input(INPUT_POST, 'user_no', FILTER_VALIDATE_INT, [
        'options' => ['min_range' => 1],
    ]) ?: 0;

    if ($action === 'edit' && $userNo > 0) {
        $stmt = $conn->prepare(
            'SELECT FullName, Birthdate, FavoriteColor, FavoritePlace, Nickname
             FROM personal_info
             WHERE UserNo = ?'
        );
        $stmt->bind_param('i', $userNo);
        $stmt->execute();
        $stmt->bind_result($name, $birthdate, $color, $place, $nickname);

        if ($stmt->fetch()) {
            $form = [
                'FullName' => $name,
                'Birthdate' => $birthdate,
                'FavoriteColor' => $color,
                'FavoritePlace' => $place,
                'Nickname' => $nickname,
            ];
            $editing = true;
        } else {
            $message = 'That record could not be found.';
        }

        $stmt->close();
    } elseif ($action === 'add' || ($action === 'update' && $userNo > 0)) {
        $editing = $action === 'update';

        foreach ($fields as $key => [$label, $maxLength]) {
            $value = $_POST[$key] ?? '';
            $form[$key] = is_string($value) ? trim($value) : '';

            if (mb_strlen($form[$key], 'UTF-8') > $maxLength) {
                $message = "$label must be $maxLength characters or fewer.";
            }
        }

        if (in_array('', $form, true)) {
            $message = 'Please fill in all five fields.';
        }

        if ($message === '') {
            $name = $form['FullName'];
            $birthdate = $form['Birthdate'];
            $color = $form['FavoriteColor'];
            $place = $form['FavoritePlace'];
            $nickname = $form['Nickname'];

            if ($editing) {
                $stmt = $conn->prepare(
                    'UPDATE personal_info
                     SET FullName = ?, Birthdate = ?, FavoriteColor = ?,
                         FavoritePlace = ?, Nickname = ?
                     WHERE UserNo = ?'
                );
                $stmt->bind_param(
                    'sssssi', $name, $birthdate, $color, $place, $nickname, $userNo
                );
            } else {
                $stmt = $conn->prepare(
                    'INSERT INTO personal_info
                     (FullName, Birthdate, FavoriteColor, FavoritePlace, Nickname)
                     VALUES (?, ?, ?, ?, ?)'
                );
                $stmt->bind_param('sssss', $name, $birthdate, $color, $place, $nickname);
            }

            $stmt->execute();
            $stmt->close();

            header('Location: index.php', true, 303);
            exit;
        }
    } elseif ($action === 'delete' && $userNo > 0) {
        $stmt = $conn->prepare('DELETE FROM personal_info WHERE UserNo = ?');
        $stmt->bind_param('i', $userNo);
        $stmt->execute();
        $stmt->close();

        header('Location: index.php', true, 303);
        exit;
    }
}

$result = $conn->query(
    'SELECT UserNo, FullName, Birthdate, FavoriteColor, FavoritePlace, Nickname
     FROM personal_info
     ORDER BY UserNo'
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Leah Pittman Wk 3 Performance Assessment</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 24px;
        }

        table {
            border-collapse: collapse;
        }

        th, td {
            border: 1px solid #666;
            padding: 8px 12px;
            text-align: left;
        }

        th {
            background-color: lightskyblue;
        }

        tbody tr:nth-child(even) {
            background-color: whitesmoke;
        }

        label {
            display: inline-block;
            min-width: 180px;
        }
    </style>
</head>
<body>
    <h1>Leah Pittman Wk 3 Performance Assessment</h1>

    <h2>Stored Personal Information</h2>

    <table>
        <thead>
            <tr>
                <th scope="col">User #</th>
                <?php foreach ($fields as [$label, $maxLength]): ?>
                    <th scope="col"><?= e($label) ?></th>
                <?php endforeach; ?>
                <th scope="col">Actions</th>
            </tr>
        </thead>
        <tbody>
            <?php if ($result->num_rows === 0): ?>
                <tr><td colspan="7">No records have been added.</td></tr>
            <?php endif; ?>

            <?php while ($row = $result->fetch_assoc()): ?>
                <tr>
                    <td><?= (int) $row['UserNo'] ?></td>
                    <?php foreach ($fields as $key => $field): ?>
                        <td><?= e($row[$key]) ?></td>
                    <?php endforeach; ?>
                    <td>
                        <form method="post">
                            <input type="hidden" name="form_token"
                                value="<?= e($_SESSION['form_token']) ?>">
                            <input type="hidden" name="user_no"
                                value="<?= (int) $row['UserNo'] ?>">
                            <button type="submit" name="action" value="edit">Edit</button>
                            <button type="submit" name="action" value="delete"
                                onclick="return confirm('Delete this record?');">Delete</button>
                        </form>
                    </td>
                </tr>
            <?php endwhile; ?>
        </tbody>
    </table>

    <h2><?= $editing ? 'Edit Record' : 'Add Record' ?></h2>

    <?php if ($message !== ''): ?>
        <p role="alert"><?= e($message) ?></p>
    <?php endif; ?>

    <form method="post">
        <input type="hidden" name="form_token" value="<?= e($_SESSION['form_token']) ?>">
        <input type="hidden" name="user_no" value="<?= $userNo ?>">

        <?php foreach ($fields as $key => [$label, $maxLength]): ?>
            <p>
                <label for="<?= e($key) ?>"><?= e($label) ?></label>
                <input type="text" id="<?= e($key) ?>" name="<?= e($key) ?>"
                    maxlength="<?= $maxLength ?>" value="<?= e($form[$key]) ?>"
                    <?php if ($key === 'Birthdate'): ?>placeholder="MM/DD/YYYY"<?php endif; ?>
                    required>
            </p>
        <?php endforeach; ?>

        <?php if ($editing): ?>
            <button type="submit" name="action" value="update">Update</button>
            <a href="index.php">Cancel</a>
        <?php else: ?>
            <button type="submit" name="action" value="add">Add</button>
        <?php endif; ?>
    </form>
</body>
</html>
<?php $conn->close(); ?>