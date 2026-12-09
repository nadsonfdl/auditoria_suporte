<?php
/**
 * Receptor de webhook do iTalk.
 * Cadastrar no iTalk: Configurações -> Integrações -> Webhooks
 *   URL: https://SEU-SERVIDOR/auditoria_suporte/public/webhook.php?token=SEU_WEBHOOK_TOKEN
 *   Eventos: conversation_created, conversation_status_changed, conversation_updated
 *            + message_created (necessário para a pesquisa de satisfação pelo WhatsApp)
 *
 * Conta da auditoria (config.php 'account_id'): espelha as conversas e alimenta a pesquisa.
 * Conta de teste da pesquisa (painel: Configurações > Pesquisa no WhatsApp): só a pesquisa,
 * nada entra no espelho nem nos indicadores.
 * Compatível com PHP 5.6+
 */
require __DIR__ . '/../src/lib.php';
require __DIR__ . '/../src/csat_whatsapp.php';
header('Content-Type: application/json');
ignore_user_abort(true);        // a pesquisa pode chamar a IA: termina mesmo se o Chatwoot desistir de esperar
@set_time_limit(120);

$token = isset($_GET['token']) ? (string)$_GET['token'] : '';
if (!hash_equals((string)cfg('webhook_token'), $token)) {
    http_response_code(403);
    echo '{"erro":"token"}';
    exit;
}

$corpo = file_get_contents('php://input');
$p = json_decode($corpo, true);
if (!is_array($p)) {
    http_response_code(400);
    echo '{"erro":"json"}';
    exit;
}

// Só duas contas são aceitas: a da auditoria e a conta (de teste) da pesquisa no WhatsApp
$conta = g($p, 'account.id', g($p, 'account_id'));
$contaAuditoria = $conta === null || (int)$conta === (int)cfg('account_id');
try {
    $contaPesquisa = $conta !== null && (int)$conta === csatWaConta();
} catch (Exception $e) {
    $contaPesquisa = false;                       // banco fora: segue só com a conta da auditoria
}
if (!$contaAuditoria && !$contaPesquisa) {
    echo '{"ok":"ignorado"}';
    exit;
}

// Assinatura do Chatwoot (cada webhook tem o seu secret):
//   X-Chatwoot-Signature: sha256=HMAC_SHA256(secret, "<X-Chatwoot-Timestamp>.<corpo bruto>")
$secret = $contaAuditoria ? (string)cfg('webhook_secret') : (string)conf('csat_wa_webhook_secret');
if ($secret !== '') {
    $tsH  = isset($_SERVER['HTTP_X_CHATWOOT_TIMESTAMP']) ? (string)$_SERVER['HTTP_X_CHATWOOT_TIMESTAMP'] : '';
    $sigH = isset($_SERVER['HTTP_X_CHATWOOT_SIGNATURE']) ? (string)$_SERVER['HTTP_X_CHATWOOT_SIGNATURE'] : '';
    $esperado = 'sha256=' . hash_hmac('sha256', $tsH . '.' . $corpo, $secret);
    // janela larga (padrão 1 dia) para aceitar os reenvios automáticos do Chatwoot
    $janela = cfg('webhook_janela_seg') ? (int)cfg('webhook_janela_seg') : 86400;
    if ($tsH === '' || !ctype_digit($tsH) || !hash_equals($esperado, $sigH) || abs(time() - (int)$tsH) > $janela) {
        http_response_code(401);
        echo '{"erro":"assinatura"}';
        exit;
    }
}

$evento = (string)g($p, 'event', '');
$eventosConversa = array('conversation_created', 'conversation_status_changed', 'conversation_updated');

try {
    // "reabriu/resolveu" causado pela resposta da pesquisa não conta como reabertura
    $daPesquisa = false;
    if ($evento === 'conversation_status_changed' && isset($p['id']) && $contaPesquisa) {
        try {
            $daPesquisa = csatWaStatusDaPesquisa($conta, (int)$p['id']);
        } catch (Exception $e) {
            error_log('webhook auditoria (pesquisa): ' . $e->getMessage());
        }
    }

    if ($contaAuditoria && in_array($evento, $eventosConversa, true) && isset($p['id'])
        && !telefoneDeTeste(g($p, 'meta.sender.phone_number'))) {      // número de teste: fora dos relatórios
        $payload = $p;
        unset($payload['messages']);
        db()->prepare("INSERT INTO auditoria.webhook_eventos (evento, conversation_id, status, payload)
                       VALUES (?, ?, ?, ?)")
            ->execute(array($daPesquisa ? 'csat_wa_status' : $evento, (int)$p['id'], g($p, 'status'), j($payload)));
        salvarConversa($p, true);
        if ($daPesquisa) {
            csatWaCorrigirEspelho();       // adiada/reaberta pela pesquisa continua resolvida nos indicadores
        }
    }

    // Pesquisa de satisfação pelo WhatsApp (erros aqui não derrubam o espelho)
    if ($contaPesquisa) {
        try {
            if ($evento === 'conversation_status_changed' && isset($p['id']) && !$daPesquisa) {
                csatWaAoResolver($p);
            } elseif ($evento === 'message_created') {
                csatWaAoMensagem($p);
            }
        } catch (Exception $e) {
            error_log('webhook auditoria (pesquisa): ' . $e->getMessage());
        }
    }
    echo '{"ok":true}';
} catch (Exception $e) {
    error_log('webhook auditoria: ' . $e->getMessage());
    http_response_code(500);
    echo '{"erro":"interno"}';
}
