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
require_once __DIR__ . '/ia.php';

// ---------------------------------------------------------------- opções da pesquisa
// Tudo vem do painel (auditoria.config). Os padrões abaixo valem enquanto o campo estiver vazio.
// Limites do WhatsApp: botão até 20 caracteres (até 3 opções), item de lista até 24 (até 10 opções).

function csatWaPadroes()
{
    return array(
        'csat_wa_notas'           => "😊 Bom|5\n😐 Regular|3\n😞 Ruim|1",
        'csat_wa_motivo_ate'      => '3',
        'csat_wa_motivos'         => "Demorou para responder\nNão resolveu\nExplicação confusa\nFui mal atendido\nErro/lentidão no sistema|sistema\nOutro motivo|outro",
        'csat_wa_comentario'      => 'baixas',
        'csat_wa_apos_comentario' => 'auto',
        'csat_wa_palavras_pedido' => 'preciso, ajuda, consegue, conseguem, como faço, não consigo, nao consigo, urgente, poderia, podem, ainda está, ainda esta, continua',
        'csat_wa_validade_horas'  => '24',
        'csat_wa_texto_livre'     => 'ia',
        'csat_wa_intervalo_horas' => '2',
        'csat_wa_txt_obrigado'    => 'Que bom! Obrigado pela avaliação 💙',
        'csat_wa_txt_motivos'     => 'Poxa, sentimos muito. O que aconteceu nesse atendimento?',
        'csat_wa_txt_lista_botao' => 'Escolher motivo',
        'csat_wa_txt_lista_nota'  => 'Avaliar',
        'csat_wa_txt_comentario'  => 'Obrigado! Se quiser, conte em uma mensagem o que aconteceu. Isso nos ajuda a melhorar.',
        'csat_wa_txt_comentario_bom' => 'Que bom! Quer deixar um comentário? É só escrever aqui.',
        'csat_wa_txt_outro'       => 'Pode contar em uma mensagem o que aconteceu?',
        'csat_wa_txt_final'       => 'Obrigado pelo retorno! Sua avaliação vai nos ajudar a melhorar o atendimento 💙',
        'csat_wa_txt_lembrete'    => 'Só um lembrete 🙂 Como foi o seu atendimento com {agente}?',
    );
}

/** conf() com o padrão da pesquisa quando o campo está vazio */
function csatWaConf($chave)
{
    $p = csatWaPadroes();
    $v = trim((string)conf($chave));
    return $v !== '' ? $v : (isset($p[$chave]) ? $p[$chave] : '');
}

function csatWaSlug($titulo, $i)
{
    $s = str_replace(' ', '_', csatWaNormalizar($titulo));
    return $s !== '' ? substr($s, 0, 40) : 'opcao' . $i;
}

/** "Título|valor" por linha -> array(slug => titulo, rating, id) */
function csatWaNotas()
{
    $r = array();
    $i = 0;
    foreach (preg_split('/\r?\n/', csatWaConf('csat_wa_notas')) as $l) {
        $l = trim($l);
        if ($l === '') {
            continue;
        }
        $i++;
        $p = explode('|', $l, 2);
        $t = trim($p[0]);
        $v = isset($p[1]) ? (int)trim($p[1]) : 0;
        $slug = csatWaSlug($t, $i);
        $r[$slug] = array('titulo' => $t, 'rating' => max(1, min(5, $v ? $v : 1)), 'id' => 'csat_' . $slug);
    }
    return $r;
}

/** "Título|sistema" ou "Título|outro" por linha. sistema = não conta na nota do atendente; outro = pede texto */
function csatWaMotivos()
{
    $r = array();
    $i = 0;
    $p0 = csatWaPadroes();
    foreach (preg_split('/\r?\n/', (string)conf('csat_wa_motivos', $p0['csat_wa_motivos'])) as $l) {   // vazio = sem motivo
        $l = trim($l);
        if ($l === '' || $l === '-') {
            continue;
        }
        $i++;
        $p = array_map('trim', explode('|', $l));
        $flags = strtolower(implode(' ', array_slice($p, 1)));
        $slug = csatWaSlug($p[0], $i);
        $r[$slug] = array('titulo' => $p[0], 'id' => 'csat_m_' . $slug,
                          'sistema' => strpos($flags, 'sistema') !== false, 'outro' => strpos($flags, 'outro') !== false);
    }
    return $r;
}

function csatWaTextos()
{
    $t = array();
    foreach (array('obrigado', 'motivos', 'lista_botao', 'lista_nota', 'comentario', 'comentario_bom', 'outro', 'final', 'lembrete') as $k) {
        $t[$k] = csatWaConf('csat_wa_txt_' . $k);
    }
    return $t;
}

/** Problemas na configuração (mostrados no painel; com problema a pesquisa não dispara) */
function csatWaProblemas()
{
    $erros = array();
    $notas = csatWaNotas();
    if (count($notas) < 2) {
        $erros[] = 'Cadastre ao menos 2 opções de nota.';
    }
    if (count($notas) > 10) {
        $erros[] = 'No máximo 10 opções de nota.';
    }
    $motivos = csatWaMotivos();
    if (count($motivos) > 10) {
        $erros[] = 'No máximo 10 motivos.';
    }
    $maxN = count($notas) <= 3 ? 20 : 24;
    foreach ($notas as $n) {
        if (csatWaLen($n['titulo']) > $maxN) {
            $erros[] = 'Nota "' . $n['titulo'] . '" tem ' . csatWaLen($n['titulo']) . ' caracteres (máx. ' . $maxN . ($maxN === 20 ? ' em botão' : ' em lista') . ').';
        }
    }
    $maxM = count($motivos) <= 3 ? 20 : 24;
    foreach ($motivos as $m) {
        if (csatWaLen($m['titulo']) > $maxM) {
            $erros[] = 'Motivo "' . $m['titulo'] . '" tem ' . csatWaLen($m['titulo']) . ' caracteres (máx. ' . $maxM . ').';
        }
    }
    if (count($motivos) > 3 && csatWaLen(csatWaConf('csat_wa_txt_lista_botao')) > 20) {
        $erros[] = 'O texto do botão da lista de motivos passa de 20 caracteres.';
    }
    if (count($notas) > 3 && csatWaLen(csatWaConf('csat_wa_txt_lista_nota')) > 20) {
        $erros[] = 'O texto do botão da lista de notas passa de 20 caracteres.';
    }
    return $erros;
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
    return confLigado('csat_wa_ativo') && csatWaCaixas() && !csatWaProblemas()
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

/**
 * Acha qual opção o cliente escolheu. null = texto livre.
 * Aceita o título puro ("😞 Ruim"), o id ("csat_ruim") e o formato que a uazapi repassa ao Chatwoot,
 * com a pergunta citada antes:  "⚙ Olá… Co…\n⚪✅\n✅ 😞 Ruim (id 😞 Ruim)"
 */
function csatWaCasar($texto, $opcoes)
{
    $texto = trim((string)$texto);
    if ($texto === '') {
        return null;
    }
    $cand = array();
    if (preg_match_all('/\(id\s+([^)]*)\)/u', $texto, $m)) {
        $cand[] = end($m[1]);                                 // "(id csat_ruim)" ou "(id 😞 Ruim)"
    }
    $linhas = preg_split('/\r?\n/', $texto);
    $ult = '';
    for ($i = count($linhas) - 1; $i >= 0; $i--) {
        if (csatWaNormalizar($linhas[$i]) !== '') {
            $ult = $linhas[$i];
            break;
        }
    }
    $cand[] = preg_replace('/\(id\s+[^)]*\)/u', '', $ult);  // "✅ 😞 Ruim"
    $cand[] = $texto;
    foreach ($cand as $c) {
        $n = csatWaNormalizar($c);
        if ($n === '') {
            continue;
        }
        foreach ($opcoes as $k => $o) {
            if ($n === csatWaNormalizar($o['titulo']) || $n === csatWaNormalizar($k) || $n === csatWaNormalizar($o['id'])) {
                return $k;
            }
        }
    }
    return null;
}

/** "~Nadson Especializado" -> "Nadson"; nome que é só telefone -> "" */
function csatWaPrimeiroNome($s)
{
    $s = trim(preg_replace('/^[^\p{L}]+/u', '', (string)$s));
    if ($s === '') {
        return '';
    }
    $p = preg_split('/\s+/', $s);
    return function_exists('mb_convert_case') ? mb_convert_case($p[0], MB_CASE_TITLE, 'UTF-8') : ucfirst($p[0]);
}

/** Comentário com cara de novo pedido (pergunta ou palavras como "preciso", "não consigo") */
function csatWaPareceNovoPedido($texto)
{
    if (strpos($texto, '?') !== false) {
        return true;
    }
    $n = ' ' . csatWaNormalizar($texto) . ' ';
    foreach (explode(',', csatWaConf('csat_wa_palavras_pedido')) as $w) {
        $w = csatWaNormalizar($w);
        if ($w !== '' && strpos($n, ' ' . $w . ' ') !== false) {
            return true;
        }
    }
    return false;
}

// ---------------------------------------------------------------- texto livre no lugar do botão
// "Foi excelente o atendimento" vira nota; "preciso de outra coisa" continua com a equipe.

/** Nota de 1 a 5 por palavras-chave (sem IA). null = não deu para saber. */
function csatWaNotaPorPalavras($texto)
{
    $n = ' ' . csatWaNormalizar($texto) . ' ';
    $n = preg_replace('/ (bom|boa) (dia|tarde|noite|final de semana|fim de semana) /', ' ', $n);   // saudação não é nota
    $palavras = count(explode(' ', trim($n)));
    if ($palavras > 15 || strpos($texto, '?') !== false) {
        return null;                                  // longo ou pergunta: provavelmente é pedido
    }
    $tem = function ($lista) use ($n) {
        foreach ($lista as $w) {
            if (strpos($n, ' ' . $w) !== false) {
                return true;
            }
        }
        return false;
    };
    $neg = preg_match('/ (nao|nada|nem) (foi |ficou |esta |estava |muito |tao )?(bom|boa|otimo|otima|excelente|legal|resolvido|resolveu)/', $n);
    if ($neg || $tem(array('pessim', 'horrivel', 'terrivel', 'ruim', 'nao gostei', 'insatisfeit', 'nao resolve', 'nao resolvi', 'decepcion', 'lament'))
        || preg_match('/(👎|😡|😠|😞|🤬)/u', $texto)) {
        return 1;
    }
    if ($tem(array('regular', 'mais ou menos', 'razoavel', 'mediano', 'normal'))) {
        return 3;
    }
    if ($tem(array('excelente', 'otim', 'perfeit', 'maravilh', 'muito bom', 'muito boa', 'top', 'adorei', 'amei', 'nota 10', 'nota 5',
                   'parabens', 'show', 'satisfeit', 'nota mil', 'sensacional', 'incrivel', 'eficiente', 'rapido'))
        || preg_match('/(👍|👏|😍|🥰|❤|💙|🙌|⭐)/u', $texto)) {
        return 5;
    }
    if ($tem(array('bom', 'boa', 'legal', 'gostei', 'resolveu', 'resolvido', 'deu certo', 'funcionou'))) {
        return 4;
    }
    return null;
}

/** Opção configurada com a nota mais próxima */
function csatWaOpcaoPorNota($rating)
{
    $melhor = null;
    $dif = 99;
    foreach (csatWaNotas() as $k => $o) {
        $d = abs($o['rating'] - $rating);
        if ($d < $dif) {
            $dif = $d;
            $melhor = $k;
        }
    }
    return $melhor;
}

/**
 * Interpreta o que o cliente escreveu no lugar de clicar.
 * Retorna null (não interpretar) ou array(avaliacao, opcao, motivo, pedido, origem).
 */
function csatWaInterpretar($row, $texto, $etapa)
{
    $modo = csatWaConf('csat_wa_texto_livre');           // ia | palavras | desligado
    if ($modo === 'desligado' || trim($texto) === '') {
        return null;
    }
    if ($modo === 'ia' && cfg('ia_api_key')) {
        try {
            $r = csatWaInterpretarIA($row, $texto, $etapa);
            if ($r !== null) {
                return $r;
            }
        } catch (Exception $e) {
            csatWaLog('IA indisponível, usando palavras-chave: ' . $e->getMessage());
        }
    }
    $nota = $etapa === 'nota' ? csatWaNotaPorPalavras($texto) : null;
    return array('avaliacao' => $nota !== null, 'opcao' => $nota !== null ? csatWaOpcaoPorNota($nota) : null,
                 'motivo' => null, 'pedido' => csatWaPareceNovoPedido($texto), 'origem' => 'palavras');
}

function csatWaInterpretarIA($row, $texto, $etapa)
{
    $notas = csatWaNotas();
    $motivos = csatWaMotivos();
    $lN = array();
    foreach ($notas as $k => $o) {
        $lN[] = "- $k: " . $o['titulo'] . ' (nota ' . $o['rating'] . ' de 5)';
    }
    $lM = array();
    foreach ($motivos as $k => $o) {
        $lM[] = "- $k: " . $o['titulo'];
    }
    $sistema = 'Você interpreta respostas de clientes a uma pesquisa de satisfação de um atendimento de suporte feita pelo WhatsApp. '
        . 'O cliente deveria clicar em um botão, mas escreveu um texto. Responda SOMENTE com JSON, sem comentários: '
        . '{"avaliacao": true|false, "opcao": "<id da nota ou null>", "motivo": "<id do motivo ou null>", "pedido": true|false, "confianca": 0.0-1.0}. '
        . 'avaliacao = o texto avalia o atendimento recebido (elogio, crítica, nota, satisfação). '
        . 'opcao = a nota que melhor representa a avaliação, escolhida entre os ids da lista. '
        . 'motivo = só se o texto explicar o que deu errado e um motivo da lista corresponder claramente; senão null. '
        . 'pedido = o cliente traz um pedido, dúvida ou problema novo que precisa de resposta da equipe (pergunta, "preciso", "não consigo", novo assunto). '
        . 'Agradecimento simples ("obrigado", "valeu") não é avaliação nem pedido. Saudação ou assunto novo ("oi", "quero falar sobre X") é pedido, não avaliação. '
        . 'Na dúvida, avaliacao=false.';
    $usuario = 'Etapa da pesquisa: ' . ($etapa === 'nota' ? 'pergunta da nota' : ($etapa === 'motivo' ? 'pergunta do motivo (nota já dada)' : 'pedido de comentário')) . "\n"
        . "Notas possíveis:\n" . implode("\n", $lN) . "\n"
        . "Motivos possíveis:\n" . ($lM ? implode("\n", $lM) : '- (nenhum)') . "\n\n"
        . 'Texto do cliente: """' . mascarar(mb_cortar($texto, 1000)) . '"""';
    $d = jsonIA(chamarIA($sistema, $usuario, 1, 10));
    if (!is_array($d)) {
        return null;
    }
    $conf = (float)g($d, 'confianca', 0);
    $opcao = (string)g($d, 'opcao', '');
    $motivo = (string)g($d, 'motivo', '');
    $aval = g($d, 'avaliacao') === true && $conf >= 0.7 && isset($notas[$opcao]);
    return array('avaliacao' => $aval, 'opcao' => $aval ? $opcao : null,
                 'motivo' => ($conf >= 0.7 && isset($motivos[$motivo])) ? $motivo : null,
                 'pedido' => g($d, 'pedido') === true, 'origem' => 'ia');
}

/** Junta textos do cliente no comentário (ex.: escreveu a nota e depois comentou) */
function csatWaJuntarComentario($row, $texto)
{
    $atual = trim((string)$row['comentario']);
    return mb_cortar($atual !== '' ? $atual . "\n" . $texto : $texto, 2000);
}

/**
 * Etiqueta enquanto a pesquisa está aberta (ex.: pesquisa_csat). Serve para a Guta, bots e
 * automações do iTalk ignorarem as respostas da pesquisa. Sai quando a pesquisa termina.
 */
function csatWaEtiquetar($row, $colocar)
{
    $etq = trim((string)conf('csat_wa_etiqueta_pesquisa'));
    if ($etq === '') {
        return;
    }
    $path = '/conversations/' . (int)$row['conversation_id'] . '/labels';
    list($c, $r) = csatWaApi('GET', $path, null);
    if ($c !== 200) {
        return;
    }
    $atuais = (array)g($r, 'payload', array());
    $tem = in_array($etq, $atuais, true);
    if ($colocar && !$tem) {
        $atuais[] = $etq;
    } elseif (!$colocar && $tem) {
        $atuais = array_values(array_diff($atuais, array($etq)));
    } else {
        return;
    }
    csatWaApi('POST', $path, array('labels' => $atuais));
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
    $choices = array();                             // uazapi: "texto|id" (o id volta na resposta)
    foreach ($opcoes as $o) {
        $max = count($opcoes) <= 3 ? 20 : 24;
        if (csatWaLen($o['titulo']) > $max) {
            return array(false, 'Opção "' . $o['titulo'] . '" passa de ' . $max . ' caracteres (limite do WhatsApp).');
        }
        $titulos[] = $o['titulo'];
        $choices[] = str_replace('|', '/', $o['titulo']) . '|' . $o['id'];
    }
    if (conf('csat_wa_envio', 'chatwoot') === 'uazapi') {
        if (count($titulos) <= 3) {
            $corpo = array('number' => normalizarFone($row['telefone']), 'type' => 'button', 'text' => $texto, 'choices' => $choices);
        } else {
            $corpo = array('number' => normalizarFone($row['telefone']), 'type' => 'list', 'text' => $texto,
                           'listButton' => $rotuloLista !== '' ? $rotuloLista : 'Escolher', 'choices' => array_merge(array('[Opções]'), $choices));
        }
        list($c, $r, $b) = csatWaUazapi('/send/menu', $corpo);
        return $c >= 200 && $c < 300 ? array(true, null) : array(false, "uazapi HTTP $c " . mb_cortar($b, 200));
    }
    $itens = array();
    foreach ($opcoes as $o) {
        $itens[] = array('title' => $o['titulo'], 'value' => $o['id']);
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
    $t = '📊 Pesquisa de satisfação: ' . ($row['rating'] !== null ? $row['nota_titulo'] . ' (' . (int)$row['rating'] . ' de 5)' : 'sem nota');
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
    // a conversa do WhatsApp é reaproveitada a cada atendimento: vale a pesquisa mais recente
    $st = db()->prepare("SELECT * FROM auditoria.csat_whatsapp WHERE conta_id = ? AND conversation_id = ? ORDER BY id DESC LIMIT 1");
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
 * Uma pesquisa por atendimento: a mesma conversa pode receber outra quando for resolvida de novo,
 * desde que não haja pesquisa em andamento nem uma enviada há menos de csat_wa_intervalo_horas.
 * $forcar = teste pelo painel: ignora caixa, etiqueta, inatividade e intervalo; encerra a pesquisa aberta e manda outra.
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
        $ant = csatWaLinha($conta, $conv);
        if ($ant && in_array($ant['etapa'], array('nota', 'motivo', 'comentario'), true)) {
            return array(false, 'já há uma pesquisa em andamento nesta conversa');
        }
        $int = max(0, (float)str_replace(',', '.', csatWaConf('csat_wa_intervalo_horas')));
        if ($ant && $int > 0 && strtotime($ant['enviado_em']) > time() - $int * 3600) {
            return array(false, 'pesquisa enviada a este cliente há menos de ' . str_replace('.', ',', $int) . ' h');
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
        // pesquisa aberta desta conversa é encerrada (o histórico fica)
        db()->prepare("UPDATE auditoria.csat_whatsapp SET etapa = CASE WHEN rating IS NULL THEN 'interrompida' ELSE 'concluida' END,
                              concluida_em = COALESCE(concluida_em, now()), reresolver_ate = NULL, resolver_pendente = false
                       WHERE conta_id = ? AND conversation_id = ? AND etapa IN ('nota', 'motivo', 'comentario')")->execute(array($conta, $conv));
    }

    $agente = trim((string)g($p, 'meta.assignee.name', ''));
    $st = db()->prepare("INSERT INTO auditoria.csat_whatsapp (conta_id, conversation_id, inbox_id, contato_id, contato_nome, telefone, agente_id, agente_nome)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                         ON CONFLICT (conta_id, conversation_id) WHERE etapa IN ('nota', 'motivo', 'comentario') DO NOTHING RETURNING *");
    $st->execute(array($conta, $conv, $inbox ? $inbox : null, g($p, 'meta.sender.id'), g($p, 'meta.sender.name'),
                       g($p, 'meta.sender.phone_number'), g($p, 'meta.assignee.id'), $agente !== '' ? $agente : null));
    $row = $st->fetch();
    if (!$row) {
        return array(false, 'já há uma pesquisa em andamento nesta conversa');
    }
    list($ok, $erro) = csatWaEnviarOpcoes($row, csatWaTextoPergunta($row, conf('csat_wa_texto')), csatWaNotas(), csatWaConf('csat_wa_txt_lista_nota'));
    if (!$ok) {
        csatWaAtualizar($row['id'], array('etapa' => 'erro', 'erro' => mb_cortar($erro, 500)));
        csatWaLog("conversa $conv: $erro");
        return array(false, $erro);
    }
    csatWaEtiquetar($row, true);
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

/** Recarrega a linha da pesquisa */
function csatWaRecarregar($row)
{
    $st = db()->prepare("SELECT * FROM auditoria.csat_whatsapp WHERE id = ?");
    $st->execute(array((int)$row['id']));
    $r = $st->fetch();
    return $r ? $r : $row;
}

/**
 * Fim da pesquisa. $resolver = a conversa reabriu só por causa da resposta: resolve de novo.
 * Sem resolver, a conversa fica aberta com a equipe (o cliente trouxe um pedido novo).
 */
function csatWaFinalizar($row, $resolver, $texto = '')
{
    csatWaAtualizar($row['id'], array('etapa' => 'concluida', 'concluida_em' => 'now()'));
    if ($texto !== '') {
        csatWaEnviarTexto($row, $texto);
    }
    $row = csatWaRecarregar($row);
    csatWaNotaPrivada($row);
    csatWaEtiquetar($row, false);
    if ($resolver) {
        csatWaReresolver($row);
    } else {
        csatWaAtualizar($row['id'], array('reresolver_ate' => null, 'resolver_pendente' => false, 'ultima_interacao_em' => 'now()'));
    }
}

/** Pede o comentário (ou encerra, se o painel disser que não pede) */
function csatWaPedirComentario($row, $texto)
{
    csatWaAtualizar($row['id'], array('etapa' => 'comentario'));
    csatWaEnviarTexto($row, $texto);
    csatWaReresolver(csatWaRecarregar($row));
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

    // pesquisa já terminou: mensagem nova do cliente é pedido de verdade. A conversa fica aberta.
    if (!in_array($row['etapa'], array('nota', 'motivo', 'comentario'), true)) {
        if ($row['reresolver_ate'] !== null) {
            csatWaAtualizar($row['id'], array('reresolver_ate' => null, 'resolver_pendente' => false));
        }
        return;
    }
    $txt = csatWaTextos();
    $modoComentario = csatWaConf('csat_wa_comentario');      // baixas | todas | nunca

    if ($row['etapa'] === 'nota') {
        $notas = csatWaNotas();
        $motivos = csatWaMotivos();
        $k = csatWaCasar($texto, $notas);
        if ($k === null) {
            // escreveu em vez de clicar: se for avaliação ("foi excelente"), vira nota
            $i = csatWaInterpretar($row, $texto, 'nota');
            if (!$i || !$i['avaliacao']) {
                // não é avaliação: é atendimento. A pesquisa para e a conversa segue aberta com a equipe.
                csatWaAtualizar($row['id'], array('etapa' => 'interrompida', 'reresolver_ate' => null, 'resolver_pendente' => false, 'ultima_interacao_em' => 'now()'));
                csatWaEtiquetar($row, false);
                return;
            }
            $k = $i['opcao'];
            $rating = $notas[$k]['rating'];
            $campos = array('nota' => $k, 'nota_titulo' => $notas[$k]['titulo'], 'rating' => $rating, 'nota_em' => 'now()',
                            'nota_origem' => 'texto_' . $i['origem'], 'comentario' => mb_cortar($texto, 2000), 'comentario_em' => 'now()');
            if ($i['motivo']) {
                $campos += array('motivo' => $motivos[$i['motivo']]['titulo'], 'motivo_sistema' => $motivos[$i['motivo']]['sistema'], 'motivo_em' => 'now()');
            }
            csatWaAtualizar($row['id'], $campos);
            csatWaGravarCsat($row['id']);
            $row = csatWaRecarregar($row);
            $txt = csatWaTextos();
            $baixa = $rating <= (int)csatWaConf('csat_wa_motivo_ate');
            if ($i['pedido']) {
                csatWaFinalizar($row, false);                // avaliou e pediu algo: a equipe responde
            } elseif ($baixa && $motivos && !$i['motivo']) {
                csatWaAtualizar($row['id'], array('etapa' => 'motivo'));
                csatWaEnviarOpcoes($row, $txt['motivos'], $motivos, $txt['lista_botao']);
                csatWaReresolver(csatWaRecarregar($row));
            } else {
                csatWaFinalizar($row, true, $baixa ? $txt['final'] : $txt['obrigado']);
            }
            return;
        }
        $rating = $notas[$k]['rating'];
        csatWaAtualizar($row['id'], array('nota' => $k, 'nota_titulo' => $notas[$k]['titulo'], 'rating' => $rating, 'nota_em' => 'now()', 'nota_origem' => 'botao'));
        csatWaGravarCsat($row['id']);
        $row = csatWaRecarregar($row);
        $baixa = $rating <= (int)csatWaConf('csat_wa_motivo_ate');
        if ($baixa && $motivos) {
            csatWaAtualizar($row['id'], array('etapa' => 'motivo'));
            list($ok, $erro) = csatWaEnviarOpcoes($row, $txt['motivos'], $motivos, $txt['lista_botao']);
            if (!$ok) {
                csatWaAtualizar($row['id'], array('erro' => mb_cortar($erro, 500)));
                csatWaFinalizar($row, true);
                return;
            }
            csatWaReresolver(csatWaRecarregar($row));
        } elseif ($modoComentario === 'todas' || ($baixa && $modoComentario === 'baixas')) {
            csatWaPedirComentario($row, $baixa ? $txt['comentario'] : $txt['comentario_bom']);
        } else {
            csatWaFinalizar($row, true, $baixa ? $txt['final'] : $txt['obrigado']);
        }
        return;
    }

    if ($row['etapa'] === 'motivo') {
        $mot = csatWaMotivos();
        $k = csatWaCasar($texto, $mot);
        if ($k === null) {
            if ($texto === '') {
                return;                                  // anexo/figurinha: espera a escolha
            }
            // escreveu em vez de escolher: a IA tenta achar o motivo no texto
            $i = csatWaInterpretar($row, $texto, 'motivo');
            $campos = array('comentario' => csatWaJuntarComentario($row, $texto), 'comentario_em' => 'now()');
            if ($i && $i['motivo'] && !$i['pedido']) {
                $campos += array('motivo' => $mot[$i['motivo']]['titulo'], 'motivo_sistema' => $mot[$i['motivo']]['sistema'], 'motivo_em' => 'now()');
                csatWaAtualizar($row['id'], $campos);
                csatWaGravarCsat($row['id']);
                csatWaFinalizar(csatWaRecarregar($row), true, csatWaConf('csat_wa_txt_final'));
                return;
            }
            // sem motivo claro ou com pedido: vira comentário e a conversa fica aberta para a equipe ver
            csatWaAtualizar($row['id'], $campos);
            csatWaGravarCsat($row['id']);
            csatWaFinalizar(csatWaRecarregar($row), false);
            return;
        }
        csatWaAtualizar($row['id'], array('motivo' => $mot[$k]['titulo'], 'motivo_sistema' => $mot[$k]['sistema'], 'motivo_em' => 'now()'));
        csatWaGravarCsat($row['id']);
        $row = csatWaRecarregar($row);
        if ($mot[$k]['outro']) {
            csatWaPedirComentario($row, $txt['outro']);
        } elseif ($modoComentario !== 'nunca') {
            csatWaPedirComentario($row, $txt['comentario']);
        } else {
            csatWaFinalizar($row, true, $txt['final']);
        }
        return;
    }

    // etapa comentario
    if ($texto === '') {
        return;
    }
    // escolheu outro motivo na lista (que ainda está na tela): soma o motivo e continua esperando o comentário
    $mot = csatWaMotivos();
    $km = csatWaCasar($texto, $mot);
    if ($km !== null) {
        $ja = array_filter(array_map('trim', explode(';', (string)$row['motivo'])));
        if (!in_array($mot[$km]['titulo'], $ja, true)) {
            $ja[] = $mot[$km]['titulo'];
        }
        $sist = ($row['motivo_sistema'] === true || $row['motivo_sistema'] === 't') || $mot[$km]['sistema'];
        csatWaAtualizar($row['id'], array('motivo' => implode('; ', $ja), 'motivo_sistema' => $sist));
        csatWaGravarCsat($row['id']);
        csatWaReresolver(csatWaRecarregar($row));
        return;
    }
    csatWaAtualizar($row['id'], array('comentario' => csatWaJuntarComentario($row, $texto), 'comentario_em' => 'now()'));
    csatWaGravarCsat($row['id']);
    // depois do comentário: resolver de novo, deixar aberta, ou (auto) deixar aberta só se parecer pedido novo
    $apos = csatWaConf('csat_wa_apos_comentario');
    $novoPedido = false;
    if ($apos === 'auto') {
        $i = csatWaConf('csat_wa_texto_livre') === 'ia' ? csatWaInterpretar($row, $texto, 'comentario') : null;
        $novoPedido = $i ? $i['pedido'] : csatWaPareceNovoPedido($texto);
    }
    $resolver = $apos === 'resolver' || ($apos === 'auto' && !$novoPedido);
    csatWaFinalizar(csatWaRecarregar($row), $resolver, $txt['final']);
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

    // validade da pesquisa: no máximo 24h (janela do WhatsApp para mensagem sem template)
    $val = max(1, min(24, (int)csatWaConf('csat_wa_validade_horas')));

    // um lembrete, sempre antes de vencer a validade
    $h = (int)conf('csat_wa_lembrete_horas', '3');
    if ($h > 0 && $h < $val) {
        $txt = csatWaTextos();
        foreach (q("SELECT * FROM auditoria.csat_whatsapp WHERE etapa = 'nota' AND lembrete_em IS NULL
                    AND enviado_em < now() - (? || ' hours')::interval AND enviado_em > now() - (? || ' minutes')::interval
                    AND conta_id = ? ORDER BY id LIMIT 30", array($h, $val * 60 - 30, csatWaConta())) as $r) {
            csatWaAtualizar($r['id'], array('lembrete_em' => 'now()'));
            csatWaEnviarOpcoes($r, csatWaTextoPergunta($r, $txt['lembrete']), csatWaNotas(), $txt['lista_nota']);
            $n['lembretes']++;
        }
    }

    // prazos: sem nota na validade; sem motivo na validade; comentário que não veio no tempo
    $min = max(5, (int)conf('csat_wa_comentario_min', '30'));
    foreach (q("SELECT * FROM auditoria.csat_whatsapp
                WHERE (etapa = 'nota'       AND enviado_em < now() - (? || ' hours')::interval)
                   OR (etapa = 'motivo'     AND nota_em    < now() - (? || ' hours')::interval)
                   OR (etapa = 'comentario' AND COALESCE(motivo_em, nota_em) < now() - (? || ' minutes')::interval)
                ORDER BY id LIMIT 200", array($val, $val, $min)) as $r) {
        csatWaAtualizar($r['id'], $r['etapa'] === 'nota' ? array('etapa' => 'sem_resposta')
                                                        : array('etapa' => 'concluida', 'concluida_em' => 'now()'));
        csatWaEtiquetar($r, false);
        $n['encerradas']++;
    }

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
