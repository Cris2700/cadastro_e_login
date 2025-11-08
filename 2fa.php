<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../header.php';

$pre = $_SESSION['pre_2fa'] ?? null;
if (!$pre) {
    header('Location: login.php');
    exit();
}

$feedback = ['message'=>'','type'=>''];

try {
    $pdo_login = new PDO("mysql:host=127.0.0.1:3316;dbname=clinica_1;charset=utf8", "root", "");
    $pdo_login->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
} catch (PDOException $e) {
    die("❌ Erro ao conectar com PDO no login: " . $e->getMessage());
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $pin = trim($_POST['pin'] ?? '');
    if (!preg_match('/^\d{6}$/', $pin)) {
        $feedback = ['message' => '❌ PIN inválido. Use 6 dígitos numéricos.', 'type' => 'error'];
    } else {
        $id = (int)$pre['id'];
        $tipo = $pre['tipo'];
        $table = ($tipo === 'medico') ? 'dentistas' : 'usuario';

        if ($tipo === 'medico') {
            $selectCols = "twofa_pin,
                COALESCE(nome_completo, nome, '') AS nome_completo,
                COALESCE(nome, '') AS nome,
                COALESCE(cro, '') AS cro,
                COALESCE(cpf, '') AS cpf,
                COALESCE(especialidade, '') AS especialidade,
                COALESCE(telefone, '') AS telefone,
                COALESCE(email, '') AS email";
        } else {
            $selectCols = "twofa_pin,
                COALESCE(nome_responsavel, '') AS nome_responsavel,
                COALESCE(nome_crianca, '') AS nome_crianca,
                COALESCE(data_nascimento, '') AS data_nascimento,
                COALESCE(cpf, '') AS cpf,
                COALESCE(telefone, '') AS telefone,
                COALESCE(email, '') AS email,
                COALESCE(cep, '') AS cep,
                COALESCE(rua, '') AS rua,
                COALESCE(bairro, '') AS bairro,
                COALESCE(cidade, '') AS cidade,
                COALESCE(estado, '') AS estado";
        }

        try {
            $stmt = $pdo_login->prepare("SELECT {$selectCols} FROM {$table} WHERE id = ?");
            $stmt->execute([$id]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (PDOException $e) {
            $row = false;
        }

        if (!$row || empty($row['twofa_pin'])) {
            $feedback = ['message' => '❌ PIN 2FA não configurado para esta conta.', 'type' => 'error'];
        } else {
            if (password_verify($pin, $row['twofa_pin'])) {
                // completar sessão igual ao set_2fa
                session_regenerate_id(true);
                $_SESSION['id'] = $id;
                $_SESSION['tipo'] = $tipo;

                if ($tipo === 'medico') {
                    $_SESSION['nome_completo'] = $row['nome_completo'] ?? '';
                    $_SESSION['nome'] = $row['nome'] ?? $_SESSION['nome_completo'];
                    $_SESSION['cro'] = $row['cro'] ?? '';
                    $_SESSION['cpf'] = $row['cpf'] ?? '';
                    $_SESSION['especialidade'] = $row['especialidade'] ?? '';
                    $_SESSION['telefone'] = $row['telefone'] ?? '';
                    $_SESSION['email'] = $row['email'] ?? '';
                } else {
                    $_SESSION['nome_responsavel'] = $row['nome_responsavel'] ?? '';
                    $_SESSION['nome_crianca'] = $row['nome_crianca'] ?? '';
                    $_SESSION['nome'] = $_SESSION['nome_crianca'];
                    $_SESSION['data_nascimento'] = $row['data_nascimento'] ?? '';
                    $_SESSION['cpf'] = $row['cpf'] ?? '';
                    $_SESSION['telefone'] = $row['telefone'] ?? '';
                    $_SESSION['email'] = $row['email'] ?? '';
                    $_SESSION['cep'] = $row['cep'] ?? '';
                    $_SESSION['rua'] = $row['rua'] ?? '';
                    $_SESSION['bairro'] = $row['bairro'] ?? '';
                    $_SESSION['cidade'] = $row['cidade'] ?? '';
                    $_SESSION['estado'] = $row['estado'] ?? '';
                }

                // remove pre_2fa
                unset($_SESSION['pre_2fa']);

                // atualiza ultimo_login (não bloqueante)
                try {
                    $uStmt = $pdo_login->prepare("UPDATE {$table} SET ultimo_login = NOW() WHERE id = ?");
                    $uStmt->execute([$id]);
                } catch (Exception $ex) {}

                // redireciona
                if ($tipo === 'medico') {
                    header('Location: ../painel_medico/painel_medico.php');
                } else {
                    header('Location: ../painel_cliente/painel_cliente.php');
                }
                exit();
            } else {
                $feedback = ['message' => '❌ PIN incorreto.', 'type' => 'error'];
            }
        }
    }
}
?>

<div class="form-container">
    <h2>Verificação 2FA</h2>
    <p>Insira o PIN de 6 dígitos configurado para sua conta.</p>

    <?php if (!empty($feedback['message'])): ?>
        <div class="feedback-message <?php echo $feedback['type']; ?>"><?php echo $feedback['message']; ?></div>
    <?php endif; ?>

    <form method="POST" action="2fa.php">
        <label for="pin">PIN</label>
        <input type="password" id="pin" name="pin" pattern="\d{6}" maxlength="6" required>
        <button type="submit">Verificar</button>
    </form>

    <p style="margin-top:12px;"><a href="login.php">Voltar ao login</a></p>
</div>

<?php include __DIR__ . '/../footer.php'; ?>