<?php

declare(strict_types=1);

require_once __DIR__ . '/functions.php';

$page = $_GET['page'] ?? 'home';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action === 'register') {
        $name = trim($_POST['name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $age = (int)($_POST['age'] ?? 0);
        $sex = $_POST['sex'] ?? 'M';
        $height = (float)($_POST['height_cm'] ?? 0);
        $weight = (float)($_POST['weight_kg'] ?? 0);
        $goal = $_POST['goal'] ?? 'maintain';
        $activity = (float)($_POST['activity_factor'] ?? 1.55);

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            flash('error', 'Dados inválidos. Verifique nome, email e senha (mínimo 6 caracteres).');
            header('Location: ?page=register');
            exit;
        }

        $tempUser = ['weight_kg' => $weight, 'height_cm' => $height, 'age' => $age, 'sex' => $sex, 'goal' => $goal, 'activity_factor' => $activity];
        $targets = calculate_targets($tempUser);

        try {
            $stmt = db()->prepare('INSERT INTO users (name,email,password_hash,age,sex,height_cm,weight_kg,goal,activity_factor,calorie_target,protein_target,carb_target,fat_target)
                VALUES (:name,:email,:hash,:age,:sex,:height,:weight,:goal,:activity,:cal,:pro,:carb,:fat)');
            $stmt->execute([
                'name' => $name,
                'email' => $email,
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'age' => $age,
                'sex' => $sex,
                'height' => $height,
                'weight' => $weight,
                'goal' => $goal,
                'activity' => $activity,
                'cal' => $targets['calories'],
                'pro' => $targets['protein'],
                'carb' => $targets['carbs'],
                'fat' => $targets['fat'],
            ]);
            flash('success', 'Cadastro realizado com sucesso! Faça login para continuar.');
            header('Location: ?page=login');
            exit;
        } catch (Throwable $e) {
            flash('error', 'Email já cadastrado ou erro ao salvar.');
            header('Location: ?page=register');
            exit;
        }
    }

    if ($action === 'login') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $password = $_POST['password'] ?? '';
        $stmt = db()->prepare('SELECT * FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $u = $stmt->fetch();

        if ($u && password_verify($password, (string)$u['password_hash'])) {
            $_SESSION['user_id'] = (int)$u['id'];
            flash('success', 'Bem-vindo(a), ' . $u['name'] . '!');
            header('Location: ?page=dashboard');
            exit;
        }

        flash('error', 'Email ou senha inválidos.');
        header('Location: ?page=login');
        exit;
    }

    if ($action === 'request_reset') {
        $email = strtolower(trim($_POST['email'] ?? ''));
        $token = bin2hex(random_bytes(16));
        $expires = (new DateTimeImmutable('+30 minutes'))->format('Y-m-d H:i:s');

        $stmt = db()->prepare('UPDATE users SET reset_token = :token, reset_expires_at = :expires WHERE email = :email');
        $stmt->execute(['token' => $token, 'expires' => $expires, 'email' => $email]);

        flash('success', "Se o email existir, use este token para redefinir: {$token}");
        header('Location: ?page=reset_password');
        exit;
    }

    if ($action === 'reset_password') {
        $token = trim($_POST['token'] ?? '');
        $password = $_POST['password'] ?? '';

        $stmt = db()->prepare('SELECT id FROM users WHERE reset_token = :token AND reset_expires_at >= :now');
        $stmt->execute(['token' => $token, 'now' => (new DateTimeImmutable())->format('Y-m-d H:i:s')]);
        $u = $stmt->fetch();

        if (!$u || strlen($password) < 6) {
            flash('error', 'Token inválido/expirado ou senha fraca.');
            header('Location: ?page=reset_password');
            exit;
        }

        $stmt = db()->prepare('UPDATE users SET password_hash=:hash, reset_token=NULL, reset_expires_at=NULL WHERE id=:id');
        $stmt->execute(['hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $u['id']]);

        flash('success', 'Senha alterada com sucesso!');
        header('Location: ?page=login');
        exit;
    }

    if ($action === 'add_meal') {
        $u = require_auth();
        $stmt = db()->prepare('INSERT INTO meals (user_id,food_name,meal_type,calories,protein,carbs,fats,eaten_at,notes)
            VALUES (:uid,:food,:type,:cal,:pro,:carb,:fat,:eaten,:notes)');
        $stmt->execute([
            'uid' => $u['id'],
            'food' => trim($_POST['food_name'] ?? ''),
            'type' => $_POST['meal_type'] ?? 'Lanche',
            'cal' => (int)($_POST['calories'] ?? 0),
            'pro' => (float)($_POST['protein'] ?? 0),
            'carb' => (float)($_POST['carbs'] ?? 0),
            'fat' => (float)($_POST['fats'] ?? 0),
            'eaten' => $_POST['eaten_at'] ?? date('Y-m-d H:i'),
            'notes' => trim($_POST['notes'] ?? ''),
        ]);
        flash('success', 'Refeição adicionada!');
        header('Location: ?page=dashboard');
        exit;
    }

    if ($action === 'add_weight') {
        $u = require_auth();
        $stmt = db()->prepare('INSERT INTO weight_logs (user_id,weight_kg,logged_at) VALUES (:uid,:weight,:logged)');
        $stmt->execute([
            'uid' => $u['id'],
            'weight' => (float)($_POST['weight_kg'] ?? 0),
            'logged' => $_POST['logged_at'] ?? date('Y-m-d'),
        ]);
        flash('success', 'Peso registrado!');
        header('Location: ?page=dashboard');
        exit;
    }

    if ($action === 'logout') {
        session_destroy();
        header('Location: ?page=home');
        exit;
    }
}

$u = user();
$flashes = consume_flashes();
?>
<!doctype html>
<html lang="pt-BR">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>GymMacro Pro</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body>
<header class="hero-header">
  <nav class="nav">
    <a href="?page=home" class="brand">🏋️ GymMacro Pro</a>
    <div>
      <?php if ($u): ?>
        <a href="?page=dashboard">Dashboard</a>
        <form method="post" class="inline">
          <input type="hidden" name="action" value="logout">
          <button>Sair</button>
        </form>
      <?php else: ?>
        <a href="?page=login">Login</a>
        <a href="?page=register" class="btn">Cadastrar</a>
      <?php endif; ?>
    </div>
  </nav>
  <div class="hero">
    <h1>Seu controle completo de dieta para academia</h1>
    <p>Calcule macros, acompanhe ganho/perda de peso e visualize progresso de calorias e metas em tempo real.</p>
    <div class="hero-actions">
      <a class="btn" href="?page=register">Começar grátis</a>
      <a class="btn ghost" href="?page=dashboard">Ver painel</a>
    </div>
  </div>
</header>

<main class="container">
  <?php foreach ($flashes as $f): ?>
    <div class="flash <?= e($f['type']) ?>"><?= e($f['message']) ?></div>
  <?php endforeach; ?>

  <?php if ($page === 'home'): ?>
    <section class="cards-grid">
      <article class="card">
        <img src="https://images.unsplash.com/photo-1517836357463-d25dfeac3438?auto=format&fit=crop&w=1200&q=80" alt="Treino">
        <h3>Cálculo inteligente de macros</h3>
        <p>Com base no seu objetivo (cutting, bulking ou manutenção).</p>
      </article>
      <article class="card">
        <img src="https://images.unsplash.com/photo-1490645935967-10de6ba17061?auto=format&fit=crop&w=1200&q=80" alt="Comida saudável">
        <h3>Registro de refeições</h3>
        <p>Adicione tudo que comeu no dia com calorias e macronutrientes.</p>
      </article>
      <article class="card">
        <img src="https://images.unsplash.com/photo-1434682881908-b43d0467b798?auto=format&fit=crop&w=1200&q=80" alt="Progresso físico">
        <h3>Estatísticas de evolução</h3>
        <p>Visualize tendência de ganho/perda de peso e cumprimento de metas.</p>
      </article>
    </section>
  <?php endif; ?>

  <?php if ($page === 'register'): ?>
    <section class="panel">
      <h2>Criar conta</h2>
      <form method="post" class="form-grid">
        <input type="hidden" name="action" value="register">
        <label>Nome <input required name="name"></label>
        <label>Email <input required type="email" name="email"></label>
        <label>Senha <input required type="password" name="password" minlength="6"></label>
        <label>Idade <input required type="number" name="age" min="13"></label>
        <label>Sexo
          <select name="sex"><option value="M">Masculino</option><option value="F">Feminino</option></select>
        </label>
        <label>Altura (cm) <input required type="number" step="0.1" name="height_cm"></label>
        <label>Peso atual (kg) <input required type="number" step="0.1" name="weight_kg"></label>
        <label>Objetivo
          <select name="goal"><option value="cut">Perder gordura</option><option value="maintain">Manter</option><option value="bulk">Ganho muscular</option></select>
        </label>
        <label>Atividade
          <select name="activity_factor">
            <option value="1.2">Sedentário</option>
            <option value="1.375">Leve</option>
            <option value="1.55" selected>Moderado</option>
            <option value="1.725">Alto</option>
            <option value="1.9">Muito alto</option>
          </select>
        </label>
        <button class="btn full">Cadastrar</button>
      </form>
    </section>
  <?php endif; ?>

  <?php if ($page === 'login'): ?>
    <section class="panel small">
      <h2>Entrar</h2>
      <form method="post">
        <input type="hidden" name="action" value="login">
        <label>Email <input required type="email" name="email"></label>
        <label>Senha <input required type="password" name="password"></label>
        <button class="btn full">Login</button>
      </form>
      <a href="?page=forgot">Esqueci minha senha</a>
    </section>
  <?php endif; ?>

  <?php if ($page === 'forgot'): ?>
    <section class="panel small">
      <h2>Recuperar conta</h2>
      <form method="post">
        <input type="hidden" name="action" value="request_reset">
        <label>Email <input required type="email" name="email"></label>
        <button class="btn full">Gerar token</button>
      </form>
    </section>
  <?php endif; ?>

  <?php if ($page === 'reset_password'): ?>
    <section class="panel small">
      <h2>Redefinir senha</h2>
      <form method="post">
        <input type="hidden" name="action" value="reset_password">
        <label>Token <input required name="token"></label>
        <label>Nova senha <input required type="password" minlength="6" name="password"></label>
        <button class="btn full">Salvar</button>
      </form>
    </section>
  <?php endif; ?>

  <?php if ($page === 'dashboard'): ?>
    <?php $u = require_auth();
      $today = date('Y-m-d');
      $targets = ['calories'=>(int)$u['calorie_target'],'protein'=>(int)$u['protein_target'],'carbs'=>(int)$u['carb_target'],'fat'=>(int)$u['fat_target']];
      $sum = day_summary((int)$u['id'], $today);
      $weightStats = weekly_weight_stats((int)$u['id']);
      $pctCalories = min(100, ($targets['calories'] > 0 ? ((float)$sum['calories'] / $targets['calories']) * 100 : 0));
      $stmt = db()->prepare('SELECT * FROM meals WHERE user_id = :uid ORDER BY eaten_at DESC LIMIT 12');
      $stmt->execute(['uid' => $u['id']]);
      $meals = $stmt->fetchAll();
    ?>
    <section class="dashboard-grid">
      <article class="panel">
        <h2>Olá, <?= e($u['name']) ?></h2>
        <p>Objetivo: <strong><?= e($u['goal']) ?></strong> · Tendência: <strong><?= e($weightStats['trend']) ?></strong></p>
        <div class="progress-wrap" data-percent="<?= number_format($pctCalories, 1, '.', '') ?>">
          <svg class="ring" viewBox="0 0 120 120">
            <circle cx="60" cy="60" r="52" class="ring-bg" />
            <circle cx="60" cy="60" r="52" class="ring-fill" />
          </svg>
          <div class="progress-text">
            <strong><?= (int)$sum['calories'] ?></strong>
            <span>/ <?= $targets['calories'] ?> kcal</span>
          </div>
        </div>
        <div class="kpis">
          <div><span>Proteína</span><strong><?= (int)$sum['protein'] ?> / <?= $targets['protein'] ?> g</strong></div>
          <div><span>Carboidratos</span><strong><?= (int)$sum['carbs'] ?> / <?= $targets['carbs'] ?> g</strong></div>
          <div><span>Gorduras</span><strong><?= (int)$sum['fats'] ?> / <?= $targets['fat'] ?> g</strong></div>
          <div><span>Variação de peso</span><strong><?= number_format($weightStats['change'], 2, ',', '.') ?> kg</strong></div>
        </div>
      </article>

      <article class="panel">
        <h3>Adicionar refeição</h3>
        <form method="post" class="form-grid">
          <input type="hidden" name="action" value="add_meal">
          <label>Comida <input required name="food_name"></label>
          <label>Tipo
            <select name="meal_type"><option>Café</option><option>Almoço</option><option>Jantar</option><option>Lanche</option><option>Pós-treino</option></select>
          </label>
          <label>Kcal <input required type="number" name="calories"></label>
          <label>Proteína (g) <input required type="number" step="0.1" name="protein"></label>
          <label>Carboidratos (g) <input required type="number" step="0.1" name="carbs"></label>
          <label>Gorduras (g) <input required type="number" step="0.1" name="fats"></label>
          <label>Data/Hora <input type="datetime-local" name="eaten_at"></label>
          <label>Anotações <input name="notes"></label>
          <button class="btn full">Salvar refeição</button>
        </form>
      </article>

      <article class="panel">
        <h3>Registrar peso</h3>
        <form method="post">
          <input type="hidden" name="action" value="add_weight">
          <label>Peso (kg) <input required type="number" step="0.1" name="weight_kg"></label>
          <label>Data <input type="date" name="logged_at"></label>
          <button class="btn full">Salvar peso</button>
        </form>
      </article>

      <article class="panel span-2">
        <h3>Últimas refeições</h3>
        <table>
          <thead><tr><th>Data</th><th>Refeição</th><th>Kcal</th><th>P/C/G</th></tr></thead>
          <tbody>
          <?php foreach ($meals as $meal): ?>
            <tr>
              <td><?= e((string)$meal['eaten_at']) ?></td>
              <td><?= e((string)$meal['food_name']) ?> <small>(<?= e((string)$meal['meal_type']) ?>)</small></td>
              <td><?= (int)$meal['calories'] ?></td>
              <td><?= number_format((float)$meal['protein'], 0) ?>/<?= number_format((float)$meal['carbs'], 0) ?>/<?= number_format((float)$meal['fats'], 0) ?></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </article>
    </section>
  <?php endif; ?>
</main>

<script src="assets/app.js"></script>
</body>
</html>
