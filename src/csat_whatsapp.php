<?php
/**
 * Pesquisa de satisfação pelo WhatsApp com botões (no lugar do link do CSAT nativo).
 *
 *   Conversa resolvida -> "Como foi esse atendimento?"  [😊 Bom] [😐 Regular] [😞 Ruim]
 *     Bom             -> agradece e acaba
 *     Regular / Ruim  -> lista de motivos -> pede um comentário (opcional)
 *
 * Disparo e respostas chegam pelo webhook do Chatwoot (public/webhook.php):
 *   conversation_status_changed (resolved) -> csatWaAoResolver()
 *   message_created (incoming)             -> csatWaAoMensagem()
 * Lembrete, prazos e a "re-resolução" de segurança rodam no bin/agendador.php.
 *
 * A resposta do cliente chega ao Chatwoot como mensagem nova e reabre a conversa.
 * O módulo resolve de novo e marca esses eventos como 'csat_wa_status', para não
 * contarem como reabertura nos indicadores.
 *
 * Tudo é configurado no painel (Configurações > Pesquisa no WhatsApp), inclusive a
 * conta do Chatwoot: dá para testar numa conta de teste antes da conta 3.
 * Depende de lib.php e notificar.php. Compatível com PHP 5.6+
 */
require_once __DIR__ . '/notificar.php';

// ---------------------------------------------------------------- opções da pesquisa
// Limites do WhatsApp: botão até 20 caracteres, item de lista até 24.

function csatWaNotas()
{
    return array(
        'bom'     => array('titulo' => '😊 Bom',     'rating' => 5),
        'regular' => array('titulo' => '😐 Regular', 'rating' => 3),
        'ruim'    => array('titulo' => '😞 Ruim',    'rating' => 1),
    );
}

/** titulo + se o motivo é do sistema (não conta na nota do agente) */
function csatWaMotivos()
{
    return array(
        'demora'       => array('titulo' => 'Demorou para responder',   'sistema' => false),
        'nao_resolveu' => array('titulo' => 'Não resolveu',             'sistema' => false),
        'confusa'      => array('titulo' => 'Explicação confusa',       'sistema' => false),
        'mal_atendido' => array('titulo' => 'Fui mal atendido',         'sistema' => false),
        'sistema'      => array('titulo' => 'Erro/lentidão no sistema', 'sistema' => true),
        'outro'        => array('titulo' => 'Outro motivo',             'sistema' => false),
    );
}

function csatWaTextos()
{
    return array(
        'obrigado_bom' => 'Que bom! Obrigado pela avaliação 💙',
        'motivos'      => 'Poxa, sentimos muito. O que aconteceu nesse atendimento?',
        'lista_botao'  => 'Escolher motivo',
        'comentario'   => 'Obrigado! Se quiser, conte em uma mensagem o que aconteceu. Isso nos ajuda a melhorar.',
        'outro'        => 'Pode contar em uma mensagem o que aconteceu?',
        'final'        => 'Obrigado pelo retorno! Sua avaliação vai nos ajudar a melhorar o atendimento 💙',
        'lembrete'     => 'Só um lembrete 🙂 Como foi o seu atendimento com {agente}?',
    );
}

// ---------------------------------------------------------------- configuração

function csatWaConta()
{
    $c = trim((string)conf('csat_wa_conta_id'));
    return ctype_digit($c) ? (int)$c : (int)cfg('account_id');
}

/** A conta da pesquisa é a mesma da auditoria? Só então a nota entra nos indicadores. */
function csatWaContaAuditoria()
{
    return csatWaConta() === (int)cfg('account_id');
}

function csatWaToken()
{
    $t = (string)conf('csat_wa_api_token');
    return $t !== '' ? $t : (string)cfg('api_token');
}

function csatWaCaixas()
{
    $ids = array();
    foreach (preg_split('/[^0-9]+/', (string)conf('csat_wa_caixas')) as $x) {
        if ($x !== '') {
            $ids[] = (int)$x;
        }
    }
    return $ids;
}

function csatWaPronto()
{
    return confLigado('csat_wa_ativo') && csatWaCaixas()
        && (conf('csat_wa_envio', 'chatwoot') !== 'uazapi' || (conf('csat_wa_uazapi_url') !== '' && conf('csat_wa_uazapi_token') !== ''));
}

// ---------------------------------------------------------------- utilidades

function csatWaLen($s)
{
    return function_exists('mb_strlen') ? mb_strlen($s, 'UTF-8') : strlen(utf8_decode($s));
}

/** minúsculas, sem acento, sem emoji/pontuação: "😞 Ruim!" -> "ruim" */
function csatWaNormalizar($s)
{
    $s = function_exists('mb_strtolower') ? mb_strtolower((string)$s, 'UTF-8') : strtolower((string)$s);
    $s = strtr($s, array('á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'ä' => 'a', 'é' => 'e', 'ê' => 'e', 'è' => 'e', 'í' => 'i', 'î' => 'i',
                         'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ò' => 'o', 'ú' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'ñ' => 'n'));
    $s = preg_replace('/[^a-z0-9]+/', ' ', $s);
    return trim(preg_replace('/\s+/', ' ', $s));
}

/** Acha qual opção o cliente escolheu (pelo título do botão/item ou pela chave). null = texto livre. */
function csatWaCasar($texto, $opcoes)
{
    $n = csatWaNormalizar($texto);
    if ($n === '') {
        return null;
    }
    foreach ($opcoes as $k => $o) {
        $t = csatWaNormalizar($o['titulo']);
        if ($n === $t || $n === csatWaNormalizar($k) || $n === 'csat ' . csatWaNormalizar($k)) {
            return $k;
        }
    }
    return null;
}

function csatWaPrimeiroNome($s)
{
    $s = trim((string)$s);
    if ($s === '' || preg_match('/^[+\d\s()-]+$/', $s)) {
        return '';                                  // contato sem nome (só o telefone)
    }
    $p = preg_split('/\s+/', $s);
    return function_exists('mb_convert_case') ? mb_convert_case($p[0], MB_CASE_TITLE, 'UTF-8') : ucfirst($p[0]);
}

function csatWaLog($msg)
{
    error_log('[auditoria csat_wa] ' . $msg);
}

// ---------------------------------------------------------------- Chatwoot / uazapi

function csatWaApi($metodo, $path, $corpo = null)
{
    $url = rtrim(cfg('italk_url'), '/') . '/api/v1/accounts/' . csatWaConta() . $path;
    return httpJson($metodo, $url, $corpo, array('api_access_token: ' . csatWaToken()));
}

function csatWaUazapi($path, $corpo)
{
    return httpJson('POST', rtrim(conf('csat_wa_uazapi_url'), '/') . $path, $corpo, array('token: ' . conf('csat_wa_uazapi_token')));
}

/** Envia pergunta com opções: até 3 vira botões, mais que isso vira lista. Retorna array(ok, erro). */
function csatWaEnviarOpcoes($row, $texto, $opcoes, $rotuloLista = '')
{
    $titulos = array();
    foreach ($opcoes as $o) {
        $max = count($opcoes) <= 3 ? 20 : 24;
        if (csatWaLen($o['titulo']) > $max) {
            return array(false, 'Opção "' . $o['titulo'] . '" passa de ' . $max . ' caracteres (limite do WhatsApp).');
        }
        $titulos[] = $o['titulo'];
    }
    if (conf('csat_wa_envio', 'chatwoot') === 'uazapi') {
        if (count($titulos) <= 3) {
            $corpo = array('number' => normalizarFone($row['telefone']), 'type' => 'button', 'text' => $texto, 'choices' => $titulos);
        } else {
            $corpo = array('number' => normalizarFone($row['telefone']), 'type' => 'list', 'text' => $texto,
                           'listButton' => $rotuloLista !== '' ? $rotuloLista : 'Escolher', 'choices' => array_merge(array('[Motivos]'), $titulos));
        }
        list($c, $r, $b) = csatWaUazapi('/send/menu', $corpo);
        return $c >= 200 && $c < 300 ? array(true, null) : array(false, "uazapi HTTP $c " . mb_cortar($b, 200));
    }
    $itens = array();
    foreach ($titulos as $t) {
        $itens[] = array('title' => $t, 'value' => $t);
    }
    list($c, $r, $b) = csatWaApi('POST', '/conversations/' . (int)$row['conversation_id'] . '/messages', array(
        'content' => $texto, 'message_type' => 'outgoing', 'private' => false,
        'content_type' => 'input_select', 'content_attributes' => array('items' => $itens),
    ));
    return $c >= 200 && $c < 300 ? array(true, null) : array(false, "Chatwoot HTTP $c " . mb_cortar($b, 200));
}

function csatWaEnviarTexto($row, $texto)
{
    if (conf('csat_wa_envio', 'chatwoot') === 'uazapi') {
        list($c, $r, $b) = csatWaUazapi('/send/text', array('number' => normalizarFone($row['telefone']), 'text' => $texto));
        return $c >= 200 && $c < 300 ? array(true, null) : array(false, "uazapi HTTP $c " . mb_cortar($b, 200));
    }
    list($c, $r, $b) = csatWaApi('POST', '/conversations/' . (int)$row['conversation_id'] . '/messages',
        array('content' => $texto, 'message_type' => 'outgoing', 'private' => false));
    return $c >= 200 && $c < 300 ? array(true, null) : array(false, "Chatwoot HTTP $c " . mb_cortar($b, 200));
}

/** Nota interna na conversa (só a equipe vê) com o resultado da pesquisa */
function csatWaNotaPrivada($row)
{
    $notas = csatWaNotas();
    $t = '📊 Pesquisa de satisfação: ' . (isset($notas[$row['nota']]) ? $notas[$row['nota']]['titulo'] : 'sem nota');
    if ($row['motivo']) {
        $t .= "\nMotivo: " . $row['motivo'] . ($row['motivo_sistema'] === true || $row['motivo_sistema'] === 't' ? ' (não conta na nota do atendente)' : '');
    }
    if ($row['comentario']) {
        $t .= "\nComentário: " . $row['comentario'];
    }
    csatWaApi('POST', '/conversations/' . (int)$row['conversation_id'] . '/messages',
        array('content' => $t, 'message_type' => 'outgoing', 'private' => true));
}

// ---------------------------------------------------------------- banco

function csatWaLinha($conta, $conv)
{
    $st = db()->prepare("SELECT * FROM auditoria.csat_whatsapp WHERE conta_id = ? AND conversation_id = ?");
    $st->execute(array((int)$conta, (int)$conv));
    $r = $st->fetch();
    return $r ? $r : null;
}

function csatWaAtualizar($id, $campos)
{
    $sets = array();
    $vals = array();
    foreach ($campos as $k => $v) {
        if ($v === 'now()') {
            $sets[] = "$k = now()";
        } else {
            $sets[] = "$k = ?";
            $vals[] = is_bool($v) ? ($v ? 'true' : 'false') : $v;
        }
    }
    $vals[] = (int)$id;
    db()->prepare("UPDATE auditoria.csat_whatsapp SET " . implode(', ', $sets) . " WHERE id = ?")->execute($vals);
}

/** O "reabriu/resolveu" desta conversa agora é efeito da pesquisa? (usado pelo webhook) */
function csatWaStatusDaPesquisa($conta, $conv)
{
    $st = db()->prepare("SELECT 1 FROM auditoria.csat_whatsapp WHERE conta_id = ? AND conversation_id = ? AND reresolver_ate > now()");
    $st->execute(array((int)$conta, (int)$conv));
    return (bool)$st->fetchColumn();
}

/**
 * Na conta da auditoria, a nota entra em espelho.csat com id negativo (não colide com o Chatwoot)
 * e daí em todos os indicadores, na fila de notas baixas e nos alertas que já existem.
 * Motivo "sistema": a nota fica sem atendente, para não pesar na nota dele.
 */
function csatWaGravarCsat($id)
{
    $st = db()->prepare("SELECT * FROM auditoria.csat_whatsapp WHERE id = ?");
    $st->execute(array((int)$id));
    $r = $st->fetch();
    if (!$r || $r['rating'] === null || (int)$r['conta_id'] !== (int)cfg('account_id')) {
        return;
    }
    $sistema  = $r['motivo_sistema'] === true || $r['motivo_sistema'] === 't';
    $feedback = trim(($r['motivo'] ? 'Motivo: ' . $r['motivo'] : '') . ($r['motivo'] && $r['comentario'] ? ' — ' : '') . (string)$r['comentario']);
    upsert('espelho.csat', array(
        'id'                => -(int)$r['id'],
        'conversation_id'   => (int)$r['conversation_id'],
        'rating'            => (int)$r['rating'],
        'feedback_message'  => $feedback !== '' ? $feedback : null,
        'assigned_agent_id' => $sistema ? null : $r['agente_id'],
        'contact_id'        => $r['contato_id'],
        'created_at'        => $r['nota_em'],
        'raw'               => j(array('origem' => 'whatsapp_botoes', 'pesquisa_id' => (int)$r['id'], 'nota' => $r['nota'],
                                       'motivo' => $r['motivo'], 'motivo_sistema' => $sistema, 'agente_id' => $r['agente_id'])),
    ));
    db()->query("SELECT auditoria.gerar_fila_csat()");
    db()->prepare("UPDATE auditoria.csat_auditoria SET feedback_cliente = ?, atendente_id = ?, rating = ? WHERE csat_id = ?")
        ->execute(array($feedback !== '' ? $feedback : null, $sistema ? null : $r['agente_id'], (int)$r['rating'], -(int)$r['id']));
}

/**
 * A resposta reabriu a conversa: marca os eventos desde o envio como da pesquisa e resolve de novo.
 * Se o Chatwoot ainda não tiver reaberto, o agendador tenta de novo nos próximos minutos.
 */
function csatWaReresolver($row)
{
    csatWaAtualizar($row['id'], array('reresolver_ate' => gmdate('c', time() + 600), 'resolver_pendente' => true, 'ultima_interacao_em' => 'now()'));
    if ((int)$row['conta_id'] === (int)cfg('account_id')) {
        db()->prepare("UPDATE auditoria.webhook_eventos SET evento = 'csat_wa_status'
                       WHERE conversation_id = ? AND evento = 'conversation_status_changed' AND recebido_em > ?::timestamptz")
            ->execute(array((int)$row['conversation_id'], $row['enviado_em']));
    }
    usleep(1500000);                               // dá tempo do Chatwoot reabrir
    csatWaTentarResolver($row['id']);
}

function csatWaTentarResolver($id)
{
    $st = db()->prepare("SELECT * FROM auditoria.csat_whatsapp WHERE id = ?");
    $st->execute(array((int)$id));
    $row = $st->fetch();
    if (!$row || !($row['resolver_pendente'] === true || $row['resolver_pendente'] === 't')) {
        return;
    }
    list($c, $conv) = csatWaApi('GET', '/conversations/' . (int)$row['conversation_id'], null);
    $status = g($conv, 'status', g($conv, 'payload.status'));
    if ($c === 200 && $status !== null && $status !== 'resolved') {
        list($c2) = csatWaApi('POST', '/conversations/' . (int)$row['conversation_id'] . '/toggle_status', array('status' => 'resolved'));
        if ($c2 >= 200 && $c2 < 300) {
            csatWaAtualizar($row['id'], array('resolver_pendente' => false));
        }
    }
}

// ---------------------------------------------------------------- eventos

/**
 * Início da pesquisa. $p = conversa no formato do webhook/API do Chatwoot.
 * $forcar = teste pelo painel: ignora caixa, etiqueta e inatividade e recomeça a pesquisa da conversa.
 * Retorna array(ok, mensagem).
 */
function csatWaIniciar($p, $forcar = false)
{
    $conv  = (int)g($p, 'id');
    $inbox = (int)g($p, 'inbox_id');
    $conta = csatWaConta();
    if (!$forcar) {
        if (!in_array($inbox, csatWaCaixas(), true)) {
            return array(false, 'caixa fora da pesquisa');
        }
        $etq = trim((string)conf('csat_wa_etiqueta'));
        if ($etq !== '' && !in_array($etq, (array)g($p, 'labels', array()), true)) {
            return array(false, 'sem a etiqueta ' . $etq);
        }
        if (csatWaLinha($conta, $conv)) {
            return array(false, 'pesquisa já enviada nesta conversa');
        }
        if (confLigado('csat_wa_pular_inatividade')) {
            // última mensagem foi da equipe e o cliente ficou em silêncio até o encerramento = falta de interação
            $ult  = g($p, 'last_non_activity_message');
            $tipo = g($ult, 'message_type');
            $quando = (int)g($ult, 'created_at', 0);
            $min = max(1, (int)conf('qa_min_inatividade', '10'));
            if (($tipo === 1 || $tipo === '1' || $tipo === 'outgoing') && $quando > 0 && $quando < time() - $min * 60) {
                return array(false, 'encerrada por falta de interação');
            }
        }
    } else {
        db()->prepare("DELETE FROM auditoria.csat_whatsapp WHERE conta_id = ? AND conversation_id = ?")->execute(array($conta, $conv));
        db()->prepare("DELETE FROM espelho.csat WHERE id < 0 AND conversation_id = ? AND ? = ?")->execute(array($conv, $conta, (int)cfg('account_id')));
    }

    $agente = trim((string)g($p, 'meta.assignee.name', ''));
    $st = db()->prepare("INSERT INTO auditoria.csat_whatsapp (conta_id, conversation_id, inbox_id, contato_id, contato_nome, telefone, agente_id, agente_nome)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?) ON CONFLICT (conta_id, conversation_id) DO NOTHING RETURNING *");
    $st->execute(array($conta, $conv, $inbox ? $inbox : null, g($p, 'meta.sender.id'), g($p, 'meta.sender.name'),
                       g($p, 'meta.sender.phone_number'), g($p, 'meta.assignee.id'), $agente !== '' ? $agente : null));
    $row = $st->fetch();
    if (!$row) {
        return array(false, 'pesquisa já enviada nesta conversa');
    }
    list($ok, $erro) = csatWaEnviarOpcoes($row, csatWaTextoPergunta($row, conf('csat_wa_texto')), csatWaNotas());
    if (!$ok) {
        csatWaAtualizar($row['id'], array('etapa' => 'erro', 'erro' => mb_cortar($erro, 500)));
        csatWaLog("conversa $conv: $erro");
        return array(false, $erro);
    }
    return array(true, 'pesquisa enviada');
}

function csatWaTextoPergunta($row, $modelo)
{
    $nome = csatWaPrimeiroNome($row['contato_nome']);
    $t = str_replace(array('{nome}', '{agente}'),
                     array($nome, $row['agente_nome'] ? $row['agente_nome'] : 'nossa equipe'), (string)$modelo);
    if ($nome === '') {
        $t = preg_replace('/^(Olá|Oi),\s*!/u', '$1!', $t);   // "Olá, !" -> "Olá!"
    }
    return $t !== '' ? $t : 'Como foi esse atendimento?';
}

/** Webhook: conversation_status_changed */
function csatWaAoResolver($p)
{
    if (!csatWaPronto() || g($p, 'status') !== 'resolved') {
        return;
    }
    list($ok, $msg) = csatWaIniciar($p, false);
    if ($ok) {
        csatWaLog('conversa ' . (int)g($p, 'id') . ': ' . $msg);
    }
}

/** Webhook: message_created. Trata só mensagens do cliente em conversa com pesquisa aberta. */
function csatWaAoMensagem($p)
{
    if (!confLigado('csat_wa_ativo')) {
        return;
    }
    $tipo = g($p, 'message_type');
    if (!($tipo === 'incoming' || $tipo === 0 || $tipo === '0') || g($p, 'private') === true) {
        return;
    }
    $conv = (int)g($p, 'conversation.display_id', g($p, 'conversation.id'));
    $row  = $conv ? csatWaLinha(csatWaConta(), $conv) : null;
    if (!$row) {
        return;
    }
    $texto = trim((string)g($p, 'content', ''));

    // pesquisa já terminou: mensagem nova do cliente é conversa de verdade (reabertura legítima)
    if (!in_array($row['etapa'], array('nota', 'motivo', 'comentario'), true)) {
        if ($row['etapa'] === 'concluida' && $row['reresolver_ate'] !== null) {
            csatWaAtualizar($row['id'], array('reresolver_ate' => null, 'resolver_pendente' => false));
        }
        return;
    }
    $txt = csatWaTextos();

    if ($row['etapa'] === 'nota') {
        $k = csatWaCasar($texto, csatWaNotas());
        if ($k === null) {
            // o cliente escreveu outra coisa: é atendimento, não resposta da pesquisa
            csatWaAtualizar($row['id'], array('etapa' => 'interrompida', 'reresolver_ate' => null, 'resolver_pendente' => false, 'ultima_interacao_em' => 'now()'));
            return;
        }
        $notas = csatWaNotas();
        $bom = $k === 'bom';
        csatWaAtualizar($row['id'], array('nota' => $k, 'rating' => $notas[$k]['rating'], 'nota_em' => 'now()',
                                          'etapa' => $bom ? 'concluida' : 'motivo', 'concluida_em' => $bom ? 'now()' : null));
        csatWaGravarCsat($row['id']);
        if ($bom) {
            csatWaEnviarTexto($row, $txt['obrigado_bom']);
        } else {
            list($ok, $erro) = csatWaEnviarOpcoes($row, $txt['motivos'], csatWaMotivos(), $txt['lista_botao']);
            if (!$ok) {
                csatWaAtualizar($row['id'], array('erro' => mb_cortar($erro, 500), 'etapa' => 'concluida', 'concluida_em' => 'now()'));
            }
        }
        $row = csatWaLinha($row['conta_id'], $row['conversation_id']);
        if ($bom) {
            csatWaNotaPrivada($row);
        }
        csatWaReresolver($row);
        return;
    }

    if ($row['etapa'] === 'motivo') {
        $mot = csatWaMotivos();
        $k = csatWaCasar($texto, $mot);
        if ($k === null) {
            if ($texto === '') {
                return;                                  // anexo/figurinha: espera a escolha
            }
            // escreveu em vez de escolher: vira comentário e a conversa fica aberta para a equipe ver
            csatWaAtualizar($row['id'], array('motivo' => $mot['outro']['titulo'], 'motivo_em' => 'now()', 'comentario' => mb_cortar($texto, 2000),
                                              'comentario_em' => 'now()', 'etapa' => 'concluida', 'concluida_em' => 'now()',
                                              'reresolver_ate' => null, 'resolver_pendente' => false, 'ultima_interacao_em' => 'now()'));
            csatWaGravarCsat($row['id']);
            csatWaNotaPrivada(csatWaLinha($row['conta_id'], $row['conversation_id']));
            return;
        }
        csatWaAtualizar($row['id'], array('motivo' => $mot[$k]['titulo'], 'motivo_sistema' => $mot[$k]['sistema'], 'motivo_em' => 'now()', 'etapa' => 'comentario'));
        csatWaGravarCsat($row['id']);
        csatWaEnviarTexto($row, $k === 'outro' ? $txt['outro'] : $txt['comentario']);
        csatWaReresolver(csatWaLinha($row['conta_id'], $row['conversation_id']));
        return;
    }

    // etapa comentario
    if ($texto === '') {
        return;
    }
    csatWaAtualizar($row['id'], array('comentario' => mb_cortar($texto, 2000), 'comentario_em' => 'now()', 'etapa' => 'concluida', 'concluida_em' => 'now()'));
    csatWaGravarCsat($row['id']);
    csatWaEnviarTexto($row, $txt['final']);
    $row = csatWaLinha($row['conta_id'], $row['conversation_id']);
    csatWaNotaPrivada($row);
    csatWaReresolver($row);
}

// ---------------------------------------------------------------- agendador (a cada 5 min)

function processarCsatWhatsapp()
{
    if (!confLigado('csat_wa_ativo')) {
        return 'desligado';
    }
    $n = array('lembretes' => 0, 'encerradas' => 0, 'resolvidas' => 0);

    // conversa que reabriu com a resposta e ainda não foi resolvida de novo
    foreach (q("SELECT id FROM auditoria.csat_whatsapp WHERE resolver_pendente AND reresolver_ate > now()") as $r) {
        csatWaTentarResolver($r['id']);
        $n['resolvidas']++;
    }
    db()->query("UPDATE auditoria.csat_whatsapp SET resolver_pendente = false WHERE resolver_pendente AND reresolver_ate <= now()");

    // um lembrete, dentro da janela de 24h do WhatsApp
    $h = (int)conf('csat_wa_lembrete_horas', '3');
    if ($h > 0) {
        $txt = csatWaTextos();
        foreach (q("SELECT * FROM auditoria.csat_whatsapp WHERE etapa = 'nota' AND lembrete_em IS NULL
                    AND enviado_em < now() - (? || ' hours')::interval AND enviado_em > now() - interval '22 hours'
                    AND conta_id = ? ORDER BY id LIMIT 30", array($h, csatWaConta())) as $r) {
            csatWaAtualizar($r['id'], array('lembrete_em' => 'now()'));
            csatWaEnviarOpcoes($r, csatWaTextoPergunta($r, $txt['lembrete']), csatWaNotas());
            $n['lembretes']++;
        }
    }

    // prazos
    $min = max(5, (int)conf('csat_wa_comentario_min', '30'));
    $st = db()->prepare("UPDATE auditoria.csat_whatsapp SET etapa = 'sem_resposta' WHERE etapa = 'nota' AND enviado_em < now() - interval '24 hours'");
    $st->execute();
    $n['encerradas'] += $st->rowCount();
    $st = db()->prepare("UPDATE auditoria.csat_whatsapp SET etapa = 'concluida', concluida_em = now()
                         WHERE (etapa = 'motivo' AND nota_em < now() - interval '24 hours')
                            OR (etapa = 'comentario' AND motivo_em < now() - (? || ' minutes')::interval)");
    $st->execute(array($min));
    $n['encerradas'] += $st->rowCount();

    return $n['lembretes'] . ' lembrete(s), ' . $n['encerradas'] . ' encerrada(s), ' . $n['resolvidas'] . ' conferida(s)';
}

/** Teste pelo painel: busca a conversa na API e envia a pesquisa agora */
function csatWaTestarConversa($conv)
{
    list($c, $r, $b) = csatWaApi('GET', '/conversations/' . (int)$conv, null);
    if ($c !== 200 || !is_array($r)) {
        return array(false, "Não achei a conversa $conv na conta " . csatWaConta() . " (HTTP $c).");
    }
    $p = isset($r['payload']) && is_array($r['payload']) && isset($r['payload']['id']) ? $r['payload'] : $r;
    if (empty($p['id'])) {
        $p['id'] = (int)$conv;
    }
    return csatWaIniciar($p, true);
}
