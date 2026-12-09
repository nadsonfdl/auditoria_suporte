<?php
/**
 * Apaga dos relatórios as conversas e pesquisas dos "Telefones de teste" (Configurações).
 *
 *   php bin/limpar_testes.php            -> só mostra o que seria apagado
 *   php bin/limpar_testes.php --apagar   -> apaga
 *
 * Mexe só no banco da auditoria (nunca no iTalk). Pesquisa ainda em andamento não é apagada.
 * Depois de cadastrar o número, o sync/webhook já não trazem mais nada dele de volta.
 */
if (php_sapi_name() !== 'cli') {
    exit;
}
require __DIR__ . '/../src/lib.php';

$apagar = in_array('--apagar', $argv, true);
$tels = trim((string)db()->query("SELECT auditoria.cfg('telefones_teste')")->fetchColumn());
if ($tels === '') {
    echo "Nenhum telefone em 'Telefones de teste' (Configurações > Pesquisa no WhatsApp). Nada a fazer.\n";
    exit(1);
}
echo "Telefones de teste: $tels\n";

$convs = db()->query("
    SELECT c.id FROM espelho.conversations c LEFT JOIN espelho.contacts ct ON ct.id = c.contact_id
     WHERE auditoria.telefone_teste(coalesce(ct.phone_number, c.raw #>> '{meta,sender,phone_number}'))
    UNION
    SELECT s.conversation_id FROM espelho.csat s JOIN espelho.contacts ct ON ct.id = s.contact_id
     WHERE auditoria.telefone_teste(ct.phone_number)
    UNION
    SELECT w.conversation_id FROM auditoria.csat_whatsapp w
     WHERE w.conta_id = " . (int)cfg('account_id') . " AND auditoria.telefone_teste(w.telefone)
    ORDER BY 1")->fetchAll(PDO::FETCH_COLUMN);
$convs = array_map('intval', $convs);
$lista = $convs ? implode(',', $convs) : '0';
echo count($convs) . " conversa(s): " . ($convs ? implode(', ', $convs) : '-') . "\n\n";

$abertas = "('nota','motivo','comentario','nota2','motivo2','comentario2')";
$passos = array(
    'Pesquisas (csat_whatsapp, concluídas)' => array(
        "SELECT count(*) FROM auditoria.csat_whatsapp WHERE auditoria.telefone_teste(telefone) AND etapa NOT IN $abertas",
        "DELETE FROM auditoria.csat_whatsapp WHERE auditoria.telefone_teste(telefone) AND etapa NOT IN $abertas"),
    'Textos enviados pela pesquisa (csat_wa_envios)' => array(
        "SELECT count(*) FROM auditoria.csat_wa_envios e WHERE NOT EXISTS (SELECT 1 FROM auditoria.csat_whatsapp w WHERE w.id = e.csat_id)",
        "DELETE FROM auditoria.csat_wa_envios e WHERE NOT EXISTS (SELECT 1 FROM auditoria.csat_whatsapp w WHERE w.id = e.csat_id)"),
    'Fila de auditoria de CSAT (csat_auditoria)' => array(
        "SELECT count(*) FROM auditoria.csat_auditoria WHERE conversation_id IN ($lista)",
        "DELETE FROM auditoria.csat_auditoria WHERE conversation_id IN ($lista)"),
    'Notas CSAT (espelho.csat)' => array(
        "SELECT count(*) FROM espelho.csat WHERE conversation_id IN ($lista)",
        "DELETE FROM espelho.csat WHERE conversation_id IN ($lista)"),
    'Avaliações de qualidade (qa_validacao)' => array(
        "SELECT count(*) FROM auditoria.qa_validacao WHERE conversation_id IN ($lista)",
        "DELETE FROM auditoria.qa_validacao WHERE conversation_id IN ($lista)"),
    'Avaliações de qualidade (qa_conversas)' => array(
        "SELECT count(*) FROM auditoria.qa_conversas WHERE conversation_id IN ($lista)",
        "DELETE FROM auditoria.qa_conversas WHERE conversation_id IN ($lista)"),
    'Eventos de status (webhook_eventos)' => array(
        "SELECT count(*) FROM auditoria.webhook_eventos WHERE conversation_id IN ($lista)",
        "DELETE FROM auditoria.webhook_eventos WHERE conversation_id IN ($lista)"),
    'Conversas (espelho.conversations)' => array(
        "SELECT count(*) FROM espelho.conversations WHERE id IN ($lista)",
        "DELETE FROM espelho.conversations WHERE id IN ($lista)"),
);

$em = db()->query("SELECT count(*) FROM auditoria.csat_whatsapp WHERE auditoria.telefone_teste(telefone) AND etapa IN $abertas")->fetchColumn();
if ($em > 0) {
    echo "Atenção: $em pesquisa(s) de teste ainda em andamento ficam (apague depois que terminarem).\n\n";
}

if ($apagar) {
    db()->beginTransaction();
}
foreach ($passos as $nome => $sql) {
    $n = (int)db()->query($sql[0])->fetchColumn();
    if ($apagar && $n > 0) {
        $n = db()->exec($sql[1]);
    }
    printf("%-50s %5d %s\n", $nome, $n, $apagar ? 'apagado(s)' : 'a apagar');
}
if ($apagar) {
    db()->commit();
    echo "\nPronto. Os relatórios já não contam esses números.\n";
} else {
    echo "\nNada foi apagado. Para apagar: php bin/limpar_testes.php --apagar\n";
}
