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

/** Etapas em que a pesquisa ainda espera o cliente (1ª pergunta: atendimento; 2ª: sistema/solução) */
function csatWaEtapasAbertas()
{
    return array('nota', 'motivo', 'comentario', 'nota2', 'motivo2', 'comentario2');
}

function csatWaEtapasSql()
{
    return "('nota', 'motivo', 'comentario', 'nota2', 'motivo2', 'comentario2')";
}

function csatWaPadroes()
{
    return array(
        // 1ª pergunta: o atendimento (é a nota que conta para o atendente)
        'csat_wa_notas'           => "😊 Bom|5\n😐 Regular|3\n😞 Ruim|1",
        'csat_wa_motivo_ate'      => '3',
        'csat_wa_motivos'         => "Demorou para responder\nNão explicou/resolveu\nFui mal atendido\nOutro motivo|outro",
        'csat_wa_comentario'      => 'nunca',
        'csat_wa_txt_obrigado'    => 'Que bom! Obrigado pela avaliação 💙',
        'csat_wa_txt_motivos'     => 'Poxa, sentimos muito. O que aconteceu nesse atendimento?',
        'csat_wa_txt_lista_botao' => 'Escolher motivo',
        'csat_wa_txt_lista_nota'  => 'Avaliar',
        'csat_wa_txt_comentario'  => 'Obrigado! Se quiser, conte em uma mensagem o que aconteceu. Isso nos ajuda a melhorar.',
        'csat_wa_txt_comentario_bom' => 'Que bom! Quer deixar um comentário? É só escrever aqui.',
        'csat_wa_txt_outro'       => 'Pode contar em uma mensagem o que aconteceu?',
        'csat_wa_txt_lembrete'    => 'Só um lembrete 🙂 Como foi o seu atendimento com {agente}?',
        // 2ª pergunta: o sistema / a solução do problema (nunca entra na nota do atendente)
        'csat_wa_p2_ativo'        => '1',
        'csat_wa_p2_texto'        => 'E como você avalia o sistema/solução do problema?',
        'csat_wa_p2_notas'        => "😍 5 - Excelente|5\n🙂 4 - Bom|4\n😐 3 - Regular|3\n🙁 2 - Ruim|2\n😡 1 - Péssimo|1",
        'csat_wa_p2_motivo_ate'   => '3',
        'csat_wa_p2_motivos'      => "Sistema lento/com erro\nCorreção demorando\nProblema de outra área\nOutro motivo|outro",
        'csat_wa_p2_comentario'   => 'altas',
        'csat_wa_p2_txt_motivos'  => 'O que aconteceu com o sistema ou a solução?',
        'csat_wa_p2_txt_lista_botao' => 'Escolher motivo',
        'csat_wa_p2_txt_lista_nota'  => 'Avaliar',
        'csat_wa_p2_txt_comentario'  => 'Obrigado! Se quiser, conte em uma mensagem o que aconteceu.',
        'csat_wa_p2_txt_comentario_bom' => 'Que bom! Quer deixar um comentário sobre o sistema? É só escrever aqui.',
        'csat_wa_p2_txt_outro'    => 'Pode contar em uma mensagem o que aconteceu?',
        // geral
        'csat_wa_txt_final'       => 'Obrigado pelo retorno! Sua avaliação vai nos ajudar a melhorar 💙',
        'csat_wa_apos_comentario' => 'auto',
        'csat_wa_palavras_pedido' => 'preciso, ajuda, consegue, conseguem, como faço, não consigo, nao consigo, urgente, poderia, podem, ainda está, ainda esta, continua',
        'csat_wa_validade_horas'  => '24',
        'csat_wa_texto_livre'     => 'ia',
        'csat_wa_intervalo_horas' => '2',
        'csat_wa_conversa_durante' => 'adiada',
    );
}

/** conf() com o padrão da pesquisa quando o campo está vazio */
function csatWaConf($chave)
{
    $p = csatWaPadroes();
    $v = trim((string)conf($chave));
    return $v !== '' ? $v : (isset($p[$chave]) ? $p[$chave] : '');
}

/** Prefixo das chaves de cada pergunta */
function csatWaPfx($q)
{
    return (int)$q === 2 ? 'csat_wa_p2_' : 'csat_wa_';
}

function csatWaP2Ativa()
{
    return csatWaConf('csat_wa_p2_ativo') === '1';
}

function csatWaSlug($titulo, $i)
{
    $s = str_replace(' ', '_', csatWaNormalizar($titulo));
    return $s !== '' ? substr($s, 0, 40) : 'opcao' . $i;
}

/** "Título|valor" por linha -> array(slug => titulo, rating, id) */
function csatWaNotas($q = 1)
{
    $r = array();
    $i = 0;
    $idp = (int)$q === 2 ? 'csat2_' : 'csat_';
    foreach (preg_split('/\r?\n/', csatWaConf(csatWaPfx($q) . 'notas')) as $l) {
        $l = trim($l);
        if ($l === '') {
            continue;
        }
        $i++;
        $p = explode('|', $l, 2);
        $t = trim($p[0]);
        $v = isset($p[1]) ? (int)trim($p[1]) : 0;
        $slug = csatWaSlug($t, $i);
        $r[$slug] = array('titulo' => $t, 'rating' => max(1, min(5, $v ? $v : 1)), 'id' => $idp . $slug);
    }
    return $r;
}

/** "Título|sistema" ou "Título|outro" por linha. sistema = não conta na nota do atendente; outro = pede texto */
function csatWaMotivos($q = 1)
{
    $r = array();
    $i = 0;
    $p0 = csatWaPadroes();
    $k = csatWaPfx($q) . 'motivos';
    $idp = (int)$q === 2 ? 'csat2_m_' : 'csat_m_';
    foreach (preg_split('/\r?\n/', (string)conf($k, $p0[$k])) as $l) {   // vazio = sem motivo
        $l = trim($l);
        if ($l === '' || $l === '-') {
            continue;
        }
        $i++;
        $p = array_map('trim', explode('|', $l));
        $flags = strtolower(implode(' ', array_slice($p, 1)));
        $slug = csatWaSlug($p[0], $i);
        $r[$slug] = array('titulo' => $p[0], 'id' => $idp . $slug,
                          'sistema' => (int)$q === 1 && strpos($flags, 'sistema') !== false, 'outro' => strpos($flags, 'outro') !== false);
    }
    return $r;
}

/** Textos da pergunta $q (os gerais — obrigado, final, lembrete — vêm sempre da 1ª) */
function csatWaTextos($q = 1)
{
    $t = array();
    $pfx = csatWaPfx($q);
    foreach (array('motivos', 'lista_botao', 'lista_nota', 'comentario', 'comentario_bom', 'outro') as $k) {
        $t[$k] = csatWaConf($pfx . 'txt_' . $k);
    }
    foreach (array('obrigado', 'final', 'lembrete') as $k) {
        $t[$k] = csatWaConf('csat_wa_txt_' . $k);
    }
    return $t;
}

/** Problemas na configuração (mostrados no painel; com problema a pesquisa não dispara) */
function csatWaProblemas()
{
    $erros = array();
    foreach (csatWaP2Ativa() ? array(1, 2) : array(1) as $q) {
        $pq = $q === 2 ? '2ª pergunta: ' : '';
        $notas = csatWaNotas($q);
        if (count($notas) < 2) {
            $erros[] = $pq . 'cadastre ao menos 2 opções de nota.';
        }
        if (count($notas) > 10) {
            $erros[] = $pq . 'no máximo 10 opções de nota.';
        }
        $motivos = csatWaMotivos($q);
        if (count($motivos) > 10) {
            $erros[] = $pq . 'no máximo 10 motivos.';
        }
        $maxN = count($notas) <= 3 ? 20 : 24;
        foreach ($notas as $n) {
            if (csatWaLen($n['titulo']) > $maxN) {
                $erros[] = $pq . 'nota "' . $n['titulo'] . '" tem ' . csatWaLen($n['titulo']) . ' caracteres (máx. ' . $maxN . ($maxN === 20 ? ' em botão' : ' em lista') . ').';
            }
        }
        $maxM = count($motivos) <= 3 ? 20 : 24;
        foreach ($motivos as $m) {
            if (csatWaLen($m['titulo']) > $maxM) {
                $erros[] = $pq . 'motivo "' . $m['titulo'] . '" tem ' . csatWaLen($m['titulo']) . ' caracteres (máx. ' . $maxM . ').';
            }
        }
        if (count($motivos) > 3 && csatWaLen(csatWaConf(csatWaPfx($q) . 'txt_lista_botao')) > 20) {
            $erros[] = $pq . 'o texto do botão da lista de motivos passa de 20 caracteres.';
        }
        if (count($notas) > 3 && csatWaLen(csatWaConf(csatWaPfx($q) . 'txt_lista_nota')) > 20) {
            $erros[] = $pq . 'o texto do botão da lista de notas passa de 20 caracteres.';
        }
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
function csatWaOpcaoPorNota($rating, $q = 1)
{
    $melhor = null;
    $dif = 99;
    foreach (csatWaNotas($q) as $k => $o) {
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
function csatWaInterpretar($row, $texto, $etapa, $q = 1)
{
    $modo = csatWaConf('csat_wa_texto_livre');           // ia | palavras | desligado
    if ($modo === 'desligado' || trim($texto) === '') {
        return null;
    }
    if ($modo === 'ia' && cfg('ia_api_key')) {
        try {
            $r = csatWaInterpretarIA($row, $texto, $etapa, $q);
            if ($r !== null) {
                return $r;
            }
        } catch (Exception $e) {
            csatWaLog('IA indisponível, usando palavras-chave: ' . $e->getMessage());
        }
    }
    $nota = $etapa === 'nota' ? csatWaNotaPorPalavras($texto) : null;
    return array('avaliacao' => $nota !== null, 'opcao' => $nota !== null ? csatWaOpcaoPorNota($nota, $q) : null,
                 'motivo' => null, 'pedido' => csatWaPareceNovoPedido($texto), 'origem' => 'palavras');
}

function csatWaInterpretarIA($row, $texto, $etapa, $q = 1)
{
    $notas = csatWaNotas($q);
    $motivos = csatWaMotivos($q);
    $lN = array();
    foreach ($notas as $k => $o) {
        $lN[] = "- $k: " . $o['titulo'] . ' (nota ' . $o['rating'] . ' de 5)';
    }
    $lM = array();
    foreach ($motivos as $k => $o) {
        $lM[] = "- $k: " . $o['titulo'];
    }
    $sobre = (int)$q === 2 ? 'o SISTEMA / a solução do problema (não o atendente)' : 'o ATENDIMENTO recebido do atendente';
    $sistema = 'Você interpreta respostas de clientes a uma pesquisa de satisfação de um atendimento de suporte feita pelo WhatsApp. '
        . 'Esta pergunta avalia ' . $sobre . '. '
        . 'O cliente deveria clicar em um botão, mas escreveu um texto. Responda SOMENTE com JSON, sem comentários: '
        . '{"avaliacao": true|false, "opcao": "<id da nota ou null>", "motivo": "<id do motivo ou null>", "pedido": true|false, "confianca": 0.0-1.0}. '
        . 'avaliacao = o texto avalia o que a pergunta pede (elogio, crítica, nota, satisfação). '
        . 'opcao = a nota que melhor representa a avaliação, escolhida entre os ids da lista. '
        . 'motivo = só se o texto explicar o que deu errado e um motivo da lista corresponder claramente; senão null. '
        . 'pedido = o cliente traz um pedido, dúvida ou problema novo que precisa de resposta da equipe (pergunta, "preciso", "não consigo", novo assunto). '
        . 'Agradecimento simples ("obrigado", "valeu") não é avaliação nem pedido. Saudação ou assunto novo ("oi", "quero falar sobre X") é pedido, não avaliação. '
        . 'Se houver a última mensagem do atendente e o texto do cliente parecer RESPOSTA a ela (sim/não, uma informação, '
        . 'continuação do assunto), então avaliacao=false e pedido=true — ex.: atendente "O Dr. atende às quartas?" e cliente "Não atende!". '
        . 'Na dúvida, avaliacao=false.';
    $fala = ($etapa === 'nota' && (int)$q === 1) ? csatWaUltimaFalaAtendente($row) : '';
    $usuario = 'Etapa da pesquisa: ' . ($etapa === 'nota' ? 'pergunta da nota' : ($etapa === 'motivo' ? 'pergunta do motivo (nota já dada)' : 'pedido de comentário')) . "\n"
        . "Notas possíveis:\n" . implode("\n", $lN) . "\n"
        . "Motivos possíveis:\n" . ($lM ? implode("\n", $lM) : '- (nenhum)') . "\n\n"
        . ($fala !== '' ? 'Última mensagem do atendente antes da pesquisa: """' . mascarar($fala) . "\"\"\"\n" : '')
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

/** "não", "não, obrigado", "nada", "tudo certo"…: o cliente recusou o comentário */
function csatWaRecusaComentario($texto)
{
    $n = csatWaNormalizar($texto);
    if ($n === '') {
        return false;
    }
    $lista = array('nao', 'n', 'nao obrigado', 'nao obrigada', 'nao obg', 'nao precisa', 'nao tenho', 'nao tenho nada', 'nada',
                   'nada a declarar', 'sem comentario', 'sem comentarios', 'obrigado', 'obrigada', 'obg', 'valeu', 'ok', 'okay',
                   'tudo certo', 'so isso', 'e isso', 'tudo bem', 'nao nao', 'nao valeu', 'ta bom', 'ta otimo', 'beleza', 'blz');
    return in_array($n, $lista, true) || (bool)preg_match('/^(nao|n)( (obrigad[oa]|obg|valeu|precisa|tenho|nada))*$/', $n);
}

/**
 * Guarda o texto que a pesquisa vai mandar. A integração da uazapi (e o próprio Chatwoot, no envio por ele)
 * copia essas mensagens para a conversa como mensagens de saída: elas não podem ser confundidas com atendente.
 */
function csatWaRegistrarEnvio($row, $texto)
{
    $n = csatWaNormalizar($texto);
    if ($n === '' || empty($row['id'])) {
        return;
    }
    db()->prepare("INSERT INTO auditoria.csat_wa_envios (csat_id, conta_id, conversation_id, texto_norm) VALUES (?, ?, ?, ?)")
        ->execute(array((int)$row['id'], (int)$row['conta_id'], (int)$row['conversation_id'], mb_cortar($n, 1000)));
}

/**
 * Envio pela uazapi: a integração copia a mensagem para o iTalk logo depois. Resolver a conversa antes da cópia chegar
 * faz a integração abrir uma conversa NOVA só para a cópia. Espera a cópia do último envio (até $seg segundos).
 * Retorna true se pode resolver.
 */
function csatWaCopiaChegou($row, $seg = 10)
{
    if (conf('csat_wa_envio', 'chatwoot') !== 'uazapi') {
        return true;
    }
    $st = db()->prepare("SELECT copiado_em IS NOT NULL OR enviado_em < now() - interval '2 minutes'
                         FROM auditoria.csat_wa_envios WHERE csat_id = ? ORDER BY id DESC LIMIT 1");
    for ($i = 0; $i <= $seg * 2; $i++) {
        $st->execute(array((int)$row['id']));
        $v = $st->fetchColumn();
        if ($v === false || $v === true || $v === 't') {
            return true;                               // nada enviado, cópia chegou, ou envio antigo
        }
        usleep(500000);
    }
    return false;
}

/** Mensagem de saída escrita por um atendente (e não a cópia de algo que a própria pesquisa mandou) */
function csatWaMensagemDeAtendente($p, $row)
{
    $mid = (int)g($p, 'id', 0);
    if (g($p, 'content_type') === 'input_select') {
        if ($mid > 0) {                                // envio pelo iTalk: guarda o id para reconhecer resposta citando esta mensagem
            db()->prepare("UPDATE auditoria.csat_wa_envios SET msg_id = ?, copiado_em = now()
                           WHERE id = (SELECT max(id) FROM auditoria.csat_wa_envios WHERE csat_id = ? AND msg_id IS NULL)")
                ->execute(array($mid, (int)$row['id']));
        }
        return false;                                  // botões/lista: só a pesquisa manda
    }
    $n = csatWaNormalizar(g($p, 'content', ''));
    if ($n === '') {
        return false;                                  // sem texto (anexo/sistema): não arrisca interromper
    }
    // cópia de um envio da pesquisa nesta conversa nas últimas horas? ("⚙️ Olá, Nadson! … - 😊 Bom - 😐 Regular …")
    $st = db()->prepare("SELECT id FROM auditoria.csat_wa_envios
                         WHERE conta_id = ? AND conversation_id = ? AND enviado_em > now() - interval '26 hours'
                           AND (position(texto_norm in ?) > 0 OR position(? in texto_norm) > 0) ORDER BY id DESC LIMIT 1");
    $st->execute(array((int)$row['conta_id'], (int)$row['conversation_id'], $n, $n));
    $eid = $st->fetchColumn();
    if ($eid) {
        db()->prepare("UPDATE auditoria.csat_wa_envios SET copiado_em = coalesce(copiado_em, now()), msg_id = coalesce(msg_id, ?) WHERE id = ?")
            ->execute(array($mid > 0 ? $mid : null, (int)$eid));
        return false;
    }
    return true;
}

/**
 * O cliente respondeu CITANDO uma mensagem (arrastar para responder) que não é da pesquisa — por exemplo, a pergunta
 * que o atendente fez antes de resolver ("O Dr. atende às quartas?" → "Não atende!", visto na 80413).
 * Isso é conversa com a equipe, não resposta da pesquisa.
 */
function csatWaRespondeOutraMensagem($p, $row)
{
    $rep = (int)g($p, 'content_attributes.in_reply_to', 0);
    if ($rep <= 0) {
        return false;
    }
    $st = db()->prepare("SELECT 1 FROM auditoria.csat_wa_envios WHERE conta_id = ? AND conversation_id = ? AND msg_id = ? LIMIT 1");
    $st->execute(array((int)$row['conta_id'], (int)$row['conversation_id'], $rep));
    return !$st->fetchColumn();
}

/**
 * Última mensagem que o atendente mandou ao cliente antes da pesquisa (contexto para a IA não confundir
 * a resposta a uma pergunta do atendente com avaliação). '' se não achar.
 */
function csatWaUltimaFalaAtendente($row)
{
    list($c, $r) = csatWaApi('GET', '/conversations/' . (int)$row['conversation_id'] . '/messages', null);
    if ($c !== 200) {
        return '';
    }
    $msgs = g($r, 'payload', array());
    $ate = strtotime((string)$row['enviado_em']);
    $ultima = '';
    foreach ((array)$msgs as $m) {
        $t = g($m, 'message_type');
        if (($t === 1 || $t === '1' || $t === 'outgoing') && g($m, 'private') !== true && g($m, 'content_type') !== 'input_select'
            && (!$ate || (int)g($m, 'created_at', 0) < $ate) && trim((string)g($m, 'content', '')) !== '') {
            $ultima = (string)g($m, 'content', '');       // a lista vem em ordem crescente: fica a mais recente
        }
    }
    return mb_cortar($ultima, 500);
}

/**
 * Repassa a mensagem do cliente para a Guta (webhook dela), sem a etiqueta pesquisa_csat, para que ela
 * trate como atendimento normal. Configurável: csat_wa_repassar_url (+ secret opcional, para a assinatura do Chatwoot).
 */
function csatWaRepassar($p)
{
    $url = trim((string)conf('csat_wa_repassar_url'));
    if ($url === '' || !is_array($p)) {
        return;
    }
    $etq = trim((string)conf('csat_wa_etiqueta_pesquisa'));
    foreach (array('labels') as $k) {
        if (isset($p[$k]) && is_array($p[$k])) {
            $p[$k] = array_values(array_diff($p[$k], array($etq)));
        }
    }
    if (isset($p['conversation']['labels']) && is_array($p['conversation']['labels'])) {
        $p['conversation']['labels'] = array_values(array_diff($p['conversation']['labels'], array($etq)));
    }
    $corpo = json_encode($p);
    $cab = array('Content-Type: application/json', 'X-Auditoria-Repasse: csat_wa');
    $secret = (string)conf('csat_wa_repassar_secret');
    if ($secret !== '') {
        $ts = (string)time();
        $cab[] = 'X-Chatwoot-Timestamp: ' . $ts;
        $cab[] = 'X-Chatwoot-Signature: sha256=' . hash_hmac('sha256', $ts . '.' . $corpo, $secret);
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, array(CURLOPT_POST => true, CURLOPT_POSTFIELDS => $corpo, CURLOPT_HTTPHEADER => $cab,
                                 CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5));
    curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    csatWaLog('repasse para a Guta, conversa ' . (int)g($p, 'conversation.id') . ': HTTP ' . $code);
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
    csatWaRegistrarEnvio($row, $texto);           // antes de enviar: a cópia no iTalk pode chegar antes da resposta da API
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
    csatWaRegistrarEnvio($row, $texto);
    if (conf('csat_wa_envio', 'chatwoot') === 'uazapi') {
        list($c, $r, $b) = csatWaUazapi('/send/text', array('number' => normalizarFone($row['telefone']), 'text' => $texto));
        return $c >= 200 && $c < 300 ? array(true, null) : array(false, "uazapi HTTP $c " . mb_cortar($b, 200));
    }
    list($c, $r, $b) = csatWaApi('POST', '/conversations/' . (int)$row['conversation_id'] . '/messages',
        array('content' => $texto, 'message_type' => 'outgoing', 'private' => false));
    return $c >= 200 && $c < 300 ? array(true, null) : array(false, "Chatwoot HTTP $c " . mb_cortar($b, 200));
}

/** Nota interna na conversa (só a equipe vê) com o resultado da pesquisa */
function csatWaNotaPrivada($row, $obs = '')
{
    $t = '📊 Pesquisa de satisfação' . "\n" . 'Atendimento: ' . ($row['rating'] !== null ? $row['nota_titulo'] . ' (' . (int)$row['rating'] . ' de 5)' : 'sem nota');
    if ($row['motivo']) {
        $t .= "\nMotivo: " . $row['motivo'] . ($row['motivo_sistema'] === true || $row['motivo_sistema'] === 't' ? ' (não conta na nota do atendente)' : '');
    }
    if ($row['comentario']) {
        $t .= "\nComentário: " . $row['comentario'];
    }
    if ($row['rating2'] !== null || $row['comentario2']) {
        $t .= "\nSistema/solução: " . ($row['rating2'] !== null ? $row['nota2_titulo'] . ' (' . (int)$row['rating2'] . ' de 5)' : 'sem nota');
        if ($row['motivo2']) {
            $t .= "\nMotivo (sistema): " . $row['motivo2'];
        }
        if ($row['comentario2']) {
            $t .= "\nComentário (sistema): " . $row['comentario2'];
        }
    }
    if ($obs !== '') {
        $t .= "\n" . $obs;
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
    if (!$r || $r['rating'] === null || (int)$r['conta_id'] !== (int)cfg('account_id') || telefoneDeTeste($r['telefone'])) {
        return;                                        // número de teste: a pesquisa roda, mas a nota não entra no CSAT
    }
    $sistema  = $r['motivo_sistema'] === true || $r['motivo_sistema'] === 't';
    $feedback = trim(($r['motivo'] ? 'Motivo: ' . $r['motivo'] : '') . ($r['motivo'] && $r['comentario'] ? ' — ' : '') . (string)$r['comentario']);
    if ($r['rating2'] !== null || $r['comentario2']) {          // 2ª pergunta: só contexto, não muda a nota do atendente
        $s2 = 'Sistema/solução: ' . ($r['rating2'] !== null ? (int)$r['rating2'] . '/5' : 'sem nota')
            . ($r['motivo2'] ? ' — ' . $r['motivo2'] : '') . ($r['comentario2'] ? ' — ' . $r['comentario2'] : '');
        $feedback = trim($feedback . ($feedback !== '' ? ' | ' : '') . $s2);
    }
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
function csatWaReresolver($row, $esperar = true)
{
    csatWaAtualizar($row['id'], array('reresolver_ate' => gmdate('c', time() + 600), 'resolver_pendente' => true, 'ultima_interacao_em' => 'now()'));
    if ((int)$row['conta_id'] === (int)cfg('account_id')) {
        db()->prepare("UPDATE auditoria.webhook_eventos SET evento = 'csat_wa_status'
                       WHERE conversation_id = ? AND evento = 'conversation_status_changed' AND recebido_em > ?::timestamptz")
            ->execute(array((int)$row['conversation_id'], $row['enviado_em']));
    }
    if ($esperar) {
        usleep(1500000);                           // dá tempo do Chatwoot reabrir
    }
    csatWaTentarResolver($row['id']);
}

/**
 * Status em que a conversa deve ficar agora:
 *  - pesquisa aberta + modo "adiada": snoozed (a resposta do cliente cai na mesma conversa, sem criar outra)
 *  - senão: resolved
 */
function csatWaStatusAlvo($row)
{
    return csatWaConf('csat_wa_conversa_durante') === 'adiada' && in_array($row['etapa'], csatWaEtapasAbertas(), true) ? 'snoozed' : 'resolved';
}

/** Até quando a conversa fica adiada: validade + 12 h de folga (o agendador resolve na validade; a folga evita a conversa
 *  voltar sozinha para a caixa de entrada se o agendador atrasar). Mensagem do cliente sempre tira do adiamento. */
function csatWaAdiarAte($row)
{
    $val = max(1, min(24, (int)csatWaConf('csat_wa_validade_horas')));
    return strtotime($row['enviado_em']) + ($val + 12) * 3600;
}

/** Leva a conversa ao status alvo (adiada ou resolvida). Retorna true se mudou ou já estava. */
function csatWaAplicarStatus($row, $alvo)
{
    list($c, $conv) = csatWaApi('GET', '/conversations/' . (int)$row['conversation_id'], null);
    $status = g($conv, 'status', g($conv, 'payload.status'));
    if ($c !== 200 || $status === null) {
        return false;
    }
    if ($status === $alvo) {
        return true;
    }
    $corpo = array('status' => $alvo);
    if ($alvo === 'snoozed') {
        $corpo['snoozed_until'] = csatWaAdiarAte($row);
    }
    list($c2) = csatWaApi('POST', '/conversations/' . (int)$row['conversation_id'] . '/toggle_status', $corpo);
    return $c2 >= 200 && $c2 < 300;
}

function csatWaTentarResolver($id)
{
    $st = db()->prepare("SELECT * FROM auditoria.csat_whatsapp WHERE id = ?");
    $st->execute(array((int)$id));
    $row = $st->fetch();
    if (!$row || !($row['resolver_pendente'] === true || $row['resolver_pendente'] === 't')) {
        return;
    }
    $alvo = csatWaStatusAlvo($row);
    if ($alvo === 'resolved' && !csatWaCopiaChegou($row, 10)) {
        return;                                        // cópia ainda não chegou: o agendador resolve depois
    }
    list($c, $conv) = csatWaApi('GET', '/conversations/' . (int)$row['conversation_id'], null);
    $status = g($conv, 'status', g($conv, 'payload.status'));
    if ($c === 200 && $status !== null && $status !== $alvo) {
        $corpo = array('status' => $alvo);
        if ($alvo === 'snoozed') {
            $corpo['snoozed_until'] = csatWaAdiarAte($row);
        }
        list($c2) = csatWaApi('POST', '/conversations/' . (int)$row['conversation_id'] . '/toggle_status', $corpo);
        if ($c2 >= 200 && $c2 < 300) {
            csatWaAtualizar($row['id'], array('resolver_pendente' => false));
        }
    }
    csatWaCorrigirEspelho();
}

/**
 * O cliente trouxe um pedido novo: a conversa volta para a equipe. A última reabertura deixa de ser "da pesquisa"
 * (conta como reabertura normal) e o espelho volta a mostrar a conversa aberta.
 */
function csatWaDevolverConversa($row, $repassar = true)
{
    csatWaAtualizar($row['id'], array('reresolver_ate' => null, 'resolver_pendente' => false, 'ultima_interacao_em' => 'now()'));
    if ($repassar && !empty($GLOBALS['csat_wa_payload'])) {
        csatWaRepassar($GLOBALS['csat_wa_payload']);   // a Guta trata a mensagem como atendimento normal
        $GLOBALS['csat_wa_payload'] = null;
    }
    if ((int)$row['conta_id'] !== (int)cfg('account_id')) {
        return;
    }
    db()->prepare("UPDATE auditoria.webhook_eventos SET evento = 'conversation_status_changed'
                   WHERE id = (SELECT id FROM auditoria.webhook_eventos
                               WHERE conversation_id = ? AND evento = 'csat_wa_status' AND status = 'open' AND recebido_em > ?::timestamptz
                               ORDER BY id DESC LIMIT 1)")
        ->execute(array((int)$row['conversation_id'], $row['enviado_em']));
    db()->prepare("UPDATE espelho.conversations SET status = 'open' WHERE id = ? AND status = 'resolved'")
        ->execute(array((int)$row['conversation_id']));
}

/**
 * Na conta da auditoria, a conversa com pesquisa em andamento (adiada ou reaberta só pela resposta) conta como
 * resolvida no espelho, desde a resolução do atendente. Corrige o que o webhook ou o sync gravarem no meio.
 */
function csatWaCorrigirEspelho()
{
    if (csatWaConta() !== (int)cfg('account_id')) {
        return;
    }
    db()->exec("UPDATE espelho.conversations c SET status = 'resolved'
                FROM auditoria.csat_whatsapp w
                WHERE w.conta_id = " . (int)cfg('account_id') . " AND w.conversation_id = c.id
                  AND (w.etapa IN " . csatWaEtapasSql() . " OR w.reresolver_ate > now())
                  AND c.status IN ('snoozed', 'open', 'pending')");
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
        if ($ant && in_array($ant['etapa'], csatWaEtapasAbertas(), true)) {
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
                       WHERE conta_id = ? AND conversation_id = ? AND etapa IN " . csatWaEtapasSql())->execute(array($conta, $conv));
    }

    // número para onde a pesquisa vai: telefone do contato ou, sem ele, o identificador do WhatsApp (…@s.whatsapp.net).
    // Grupo do WhatsApp (…@g.us) ou contato sem número: não envia (a uazapi recusaria com "missing required fields").
    $tel = trim((string)g($p, 'meta.sender.phone_number', ''));
    $ident = (string)g($p, 'meta.sender.identifier', '');
    if (stripos($ident, '@g.us') !== false) {
        return array(false, 'grupo do WhatsApp: sem pesquisa');
    }
    if (preg_replace('/\D+/', '', $tel) === '' && preg_match('/^(\d{10,15})@s\.whatsapp\.net$/', $ident, $m)) {
        $tel = '+' . $m[1];
    }
    if (conf('csat_wa_envio', 'chatwoot') === 'uazapi' && strlen(preg_replace('/\D+/', '', $tel)) < 10) {
        csatWaLog("conversa $conv: contato sem telefone, pesquisa não enviada");
        return array(false, 'contato sem telefone no iTalk');
    }

    $agente = trim((string)g($p, 'meta.assignee.name', ''));
    $st = db()->prepare("INSERT INTO auditoria.csat_whatsapp (conta_id, conversation_id, inbox_id, contato_id, contato_nome, telefone, agente_id, agente_nome)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                         ON CONFLICT (conta_id, conversation_id) WHERE etapa IN " . csatWaEtapasSql() . " DO NOTHING RETURNING *");
    $st->execute(array($conta, $conv, $inbox ? $inbox : null, g($p, 'meta.sender.id'), g($p, 'meta.sender.name'),
                       $tel, g($p, 'meta.assignee.id'), $agente !== '' ? $agente : null));
    $row = $st->fetch();
    if (!$row) {
        return array(false, 'já há uma pesquisa em andamento nesta conversa');
    }
    // ANTES de enviar: etiqueta (a Guta ignora) e conversa adiada. A integração da uazapi copia a pergunta para o iTalk
    // na hora do envio; se a conversa ainda estiver resolvida, ela abre uma conversa NOVA para a cópia (visto na 80432).
    csatWaEtiquetar($row, true);
    $adiar = csatWaConf('csat_wa_conversa_durante') === 'adiada';
    if ($adiar) {
        csatWaAtualizar($row['id'], array('reresolver_ate' => gmdate('c', time() + 600), 'ultima_interacao_em' => 'now()'));
        if (!csatWaAplicarStatus($row, 'snoozed')) {
            usleep(500000);
            if (!csatWaAplicarStatus($row, 'snoozed')) {
                // sem conseguir adiar, não envia: a resposta e a cópia abririam conversa nova
                csatWaAtualizar($row['id'], array('etapa' => 'erro', 'erro' => 'não consegui adiar a conversa antes de enviar', 'reresolver_ate' => null));
                csatWaEtiquetar($row, false);
                csatWaLog("conversa $conv: não consegui adiar antes de enviar");
                return array(false, 'não consegui adiar a conversa antes de enviar');
            }
        }
        csatWaCorrigirEspelho();
    }
    list($ok, $erro) = csatWaEnviarOpcoes($row, csatWaTextoPergunta($row, conf('csat_wa_texto')), csatWaNotas(), csatWaConf('csat_wa_txt_lista_nota'));
    if (!$ok) {
        csatWaAtualizar($row['id'], array('etapa' => 'erro', 'erro' => mb_cortar($erro, 500)));
        csatWaLog("conversa $conv: $erro");
        csatWaEtiquetar($row, false);
        if ($adiar) {
            csatWaAplicarStatus(csatWaRecarregar($row), 'resolved');     // não enviou: volta a resolvida
        }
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
    csatWaNotaPrivada($row, $resolver ? '' : '↩️ O cliente mandou uma mensagem que não é resposta da pesquisa: a conversa voltou para o atendimento.');
    csatWaEtiquetar($row, false);
    if ($resolver) {
        csatWaReresolver($row);
    } else {
        csatWaDevolverConversa(csatWaRecarregar($row));      // pedido novo: fica aberta com a equipe
    }
}

/** Colunas de cada pergunta na tabela auditoria.csat_whatsapp */
function csatWaCols($q)
{
    if ((int)$q === 2) {
        return array('nota' => 'nota2', 'titulo' => 'nota2_titulo', 'rating' => 'rating2', 'origem' => 'nota2_origem', 'nota_em' => 'nota2_em',
                     'motivo' => 'motivo2', 'motivo_em' => 'motivo2_em', 'sistema' => null, 'comentario' => 'comentario2', 'comentario_em' => 'comentario2_em', 'suf' => '2');
    }
    return array('nota' => 'nota', 'titulo' => 'nota_titulo', 'rating' => 'rating', 'origem' => 'nota_origem', 'nota_em' => 'nota_em',
                 'motivo' => 'motivo', 'motivo_em' => 'motivo_em', 'sistema' => 'motivo_sistema', 'comentario' => 'comentario', 'comentario_em' => 'comentario_em', 'suf' => '');
}

/** Junta texto ao comentário da pergunta $q */
function csatWaJuntarComentarioQ($row, $texto, $q)
{
    $c = csatWaCols($q);
    $atual = trim((string)$row[$c['comentario']]);
    return mb_cortar($atual !== '' ? $atual . "\n" . $texto : $texto, 2000);
}

/** Pede comentário/texto e espera (etapa comentario ou comentario2) */
function csatWaPedirComentario($row, $texto, $q = 1)
{
    $c = csatWaCols($q);
    csatWaAtualizar($row['id'], array('etapa' => 'comentario' . $c['suf']));
    csatWaEnviarTexto($row, $texto);
    csatWaReresolver(csatWaRecarregar($row));
}

/** O modo de comentário da pergunta pede comentário para esta nota? */
function csatWaPedeComentario($q, $baixa)
{
    $m = csatWaConf(csatWaPfx($q) . 'comentario');            // baixas | altas | todas | nunca
    return $m === 'todas' || ($m === 'baixas' && $baixa) || ($m === 'altas' && !$baixa);
}

/**
 * Terminou a pergunta $q. Depois da 1ª vem a 2ª (se ligada); depois da 2ª, o agradecimento final.
 * $antes = texto a mandar antes da próxima pergunta (ex.: "Que bom! Obrigado…" depois de nota boa).
 */
function csatWaProxima($row, $q, $antes = '')
{
    if ((int)$q === 1 && csatWaP2Ativa()) {
        if ($antes !== '') {
            csatWaEnviarTexto($row, $antes);
        }
        csatWaAtualizar($row['id'], array('etapa' => 'nota2'));
        $t2 = csatWaTextos(2);
        list($ok, $erro) = csatWaEnviarOpcoes($row, csatWaTextoPergunta($row, csatWaConf('csat_wa_p2_texto')), csatWaNotas(2), $t2['lista_nota']);
        if (!$ok) {
            csatWaAtualizar($row['id'], array('erro' => mb_cortar($erro, 500)));
            csatWaFinalizar(csatWaRecarregar($row), true, csatWaConf('csat_wa_txt_final'));
            return;
        }
        csatWaReresolver(csatWaRecarregar($row));
        return;
    }
    $txt = csatWaTextos(1);
    csatWaFinalizar($row, true, (int)$q === 1 && $antes !== '' ? $antes : $txt['final']);
}

/** Webhook: message_created. Trata só mensagens do cliente em conversa com pesquisa aberta. */
function csatWaAoMensagem($p)
{
    if (!confLigado('csat_wa_ativo')) {
        return;
    }
    $tipo = g($p, 'message_type');
    $entrada = $tipo === 'incoming' || $tipo === 0 || $tipo === '0';
    $saida = $tipo === 'outgoing' || $tipo === 1 || $tipo === '1';
    if (g($p, 'private') === true || (!$entrada && !$saida)) {
        return;
    }
    $conv = (int)g($p, 'conversation.display_id', g($p, 'conversation.id'));
    $row  = $conv ? csatWaLinha(csatWaConta(), $conv) : null;
    if (!$row) {
        return;
    }
    if ($saida) {
        // um atendente escreveu ao cliente com a pesquisa aberta: a conversa voltou a ser atendimento. A pesquisa sai do caminho.
        if (in_array($row['etapa'], csatWaEtapasAbertas(), true) && csatWaMensagemDeAtendente($p, $row)) {
            csatWaAtualizar($row['id'], array('etapa' => 'interrompida', 'erro' => 'atendente retomou a conversa'));
            csatWaEtiquetar($row, false);
            csatWaDevolverConversa(csatWaRecarregar($row), false);
            csatWaAplicarStatus($row, 'open');            // se estava adiada, volta para a caixa de entrada
        }
        return;
    }
    // a mesma mensagem nunca é tratada duas vezes (webhook repetido ou conferência do agendador)
    $mid = (int)g($p, 'id', 0);
    if ($mid > 0) {
        $st = db()->prepare("UPDATE auditoria.csat_whatsapp SET ultima_msg_id = ? WHERE id = ? AND (ultima_msg_id IS NULL OR ultima_msg_id < ?)");
        $st->execute(array($mid, (int)$row['id'], $mid));
        if ($st->rowCount() === 0) {
            return;
        }
    }
    $GLOBALS['csat_wa_payload'] = $p;                   // para repassar à Guta se for pedido de verdade
    $texto = trim((string)g($p, 'content', ''));

    // pesquisa já terminou: mensagem nova do cliente é pedido de verdade. A conversa fica aberta.
    if (!in_array($row['etapa'], csatWaEtapasAbertas(), true)) {
        if ($row['reresolver_ate'] !== null) {
            csatWaDevolverConversa($row);
        }
        return;
    }
    $q = substr($row['etapa'], -1) === '2' ? 2 : 1;
    $etapa = rtrim($row['etapa'], '2');                     // nota | motivo | comentario
    $c = csatWaCols($q);
    $txt = csatWaTextos($q);
    $notas = csatWaNotas($q);
    $motivos = csatWaMotivos($q);
    $ate = (int)csatWaConf(csatWaPfx($q) . 'motivo_ate');

    // respondeu citando outra mensagem (ex.: a pergunta do atendente): é conversa, não pesquisa — salvo se casar com um botão
    if (csatWaRespondeOutraMensagem($p, $row)) {
        $lista = $etapa === 'nota' ? $notas : ($motivos ? $motivos : array());
        if (!$lista || csatWaCasar($texto, $lista) === null) {
            if ($row['etapa'] === 'nota') {
                csatWaAtualizar($row['id'], array('etapa' => 'interrompida', 'erro' => 'cliente respondeu a outra mensagem'));
                csatWaEtiquetar($row, false);
                csatWaDevolverConversa(csatWaRecarregar($row));
            } else {
                csatWaFinalizar($row, false);
            }
            return;
        }
    }

    if ($etapa === 'nota') {
        $k = csatWaCasar($texto, $notas);
        $i = null;
        if ($k === null) {
            // escreveu em vez de clicar: se for avaliação ("foi excelente"), vira nota
            $i = csatWaInterpretar($row, $texto, 'nota', $q);
            if (!$i || !$i['avaliacao']) {
                if ($q === 1) {
                    // não é avaliação: é atendimento. A pesquisa para e a conversa segue aberta com a equipe.
                    csatWaAtualizar($row['id'], array('etapa' => 'interrompida'));
                    csatWaEtiquetar($row, false);
                    csatWaDevolverConversa(csatWaRecarregar($row));
                    return;
                }
                if ($texto === '') {
                    csatWaFinalizar($row, false);           // áudio/foto no lugar da nota do sistema: atendimento
                    return;
                }
                // 2ª pergunta: o texto vira comentário sobre o sistema; com qualquer sinal de pedido, vai para o atendimento
                $pedido = ($i && $i['pedido']) || csatWaPareceNovoPedido($texto);
                if (!$pedido && !csatWaRecusaComentario($texto)) {      // pedido não é comentário: vai só para o atendimento
                    csatWaAtualizar($row['id'], array($c['comentario'] => csatWaJuntarComentarioQ($row, $texto, 2), $c['comentario_em'] => 'now()'));
                    csatWaGravarCsat($row['id']);
                }
                csatWaFinalizar(csatWaRecarregar($row), !$pedido, $pedido ? '' : $txt['final']);
                return;
            }
            $k = $i['opcao'];
        }
        $rating = $notas[$k]['rating'];
        $campos = array($c['nota'] => $k, $c['titulo'] => $notas[$k]['titulo'], $c['rating'] => $rating, $c['nota_em'] => 'now()',
                        $c['origem'] => $i ? 'texto_' . $i['origem'] : 'botao');
        if ($i) {
            $campos[$c['comentario']] = csatWaJuntarComentarioQ($row, $texto, $q);
            $campos[$c['comentario_em']] = 'now()';
            if ($i['motivo']) {
                $campos[$c['motivo']] = $motivos[$i['motivo']]['titulo'];
                $campos[$c['motivo_em']] = 'now()';
                if ($c['sistema']) {
                    $campos[$c['sistema']] = $motivos[$i['motivo']]['sistema'];
                }
            }
        }
        csatWaAtualizar($row['id'], $campos);
        csatWaGravarCsat($row['id']);
        $row = csatWaRecarregar($row);
        $baixa = $rating <= $ate;
        if ($i && $i['pedido']) {
            csatWaFinalizar($row, false);                    // avaliou e pediu algo: a equipe responde
        } elseif ($baixa && $motivos && !($i && $i['motivo'])) {
            csatWaAtualizar($row['id'], array('etapa' => 'motivo' . $c['suf']));
            list($ok, $erro) = csatWaEnviarOpcoes($row, $txt['motivos'], $motivos, $txt['lista_botao']);
            if (!$ok) {
                csatWaAtualizar($row['id'], array('erro' => mb_cortar($erro, 500)));
                csatWaProxima(csatWaRecarregar($row), $q);
                return;
            }
            csatWaReresolver(csatWaRecarregar($row));
        } elseif (!$i && csatWaPedeComentario($q, $baixa)) {
            csatWaPedirComentario($row, $baixa ? $txt['comentario'] : $txt['comentario_bom'], $q);
        } else {
            csatWaProxima($row, $q, $baixa ? '' : $txt['obrigado']);
        }
        return;
    }

    if ($etapa === 'motivo') {
        $k = csatWaCasar($texto, $motivos);
        if ($k === null) {
            if ($texto === '') {
                // áudio, foto, figurinha: a pesquisa não entende; vai para o atendimento (a nota já dada fica)
                csatWaFinalizar($row, false);
                return;
            }
            // escreveu em vez de escolher: a IA tenta achar o motivo no texto
            $i = csatWaInterpretar($row, $texto, 'motivo', $q);
            $campos = array($c['comentario'] => csatWaJuntarComentarioQ($row, $texto, $q), $c['comentario_em'] => 'now()');
            if ($i && $i['motivo'] && !$i['pedido']) {
                $campos[$c['motivo']] = $motivos[$i['motivo']]['titulo'];
                $campos[$c['motivo_em']] = 'now()';
                if ($c['sistema']) {
                    $campos[$c['sistema']] = $motivos[$i['motivo']]['sistema'];
                }
                csatWaAtualizar($row['id'], $campos);
                csatWaGravarCsat($row['id']);
                csatWaProxima(csatWaRecarregar($row), $q);
                return;
            }
            // sem motivo claro ou com pedido: vira comentário e a conversa fica aberta para a equipe ver
            csatWaAtualizar($row['id'], $campos);
            csatWaGravarCsat($row['id']);
            csatWaFinalizar(csatWaRecarregar($row), false);
            return;
        }
        $campos = array($c['motivo'] => $motivos[$k]['titulo'], $c['motivo_em'] => 'now()');
        if ($c['sistema']) {
            $campos[$c['sistema']] = $motivos[$k]['sistema'];
        }
        csatWaAtualizar($row['id'], $campos);
        csatWaGravarCsat($row['id']);
        $row = csatWaRecarregar($row);
        if ($motivos[$k]['outro']) {
            csatWaPedirComentario($row, $txt['outro'], $q);
        } elseif (csatWaPedeComentario($q, true)) {
            csatWaPedirComentario($row, $txt['comentario'], $q);
        } else {
            csatWaProxima($row, $q);
        }
        return;
    }

    // etapa comentario / comentario2
    if ($texto === '') {
        // áudio, foto, figurinha no lugar do comentário: vai para o atendimento ouvir/ver
        csatWaFinalizar($row, false);
        return;
    }
    // escolheu outro motivo na lista (que ainda está na tela): soma o motivo e continua esperando o comentário
    $km = $motivos ? csatWaCasar($texto, $motivos) : null;
    if ($km !== null) {
        $ja = array_filter(array_map('trim', explode(';', (string)$row[$c['motivo']])));
        if (!in_array($motivos[$km]['titulo'], $ja, true)) {
            $ja[] = $motivos[$km]['titulo'];
        }
        $campos = array($c['motivo'] => implode('; ', $ja));
        if ($c['sistema']) {
            $campos[$c['sistema']] = ($row[$c['sistema']] === true || $row[$c['sistema']] === 't') || $motivos[$km]['sistema'];
        }
        csatWaAtualizar($row['id'], $campos);
        csatWaGravarCsat($row['id']);
        csatWaReresolver(csatWaRecarregar($row));
        return;
    }
    if (csatWaRecusaComentario($texto)) {
        // "não, obrigado": não é comentário, segue o fluxo
        if ($q === 1 && csatWaP2Ativa()) {
            csatWaProxima($row, 1);
        } else {
            csatWaFinalizar($row, true, $txt['final']);
        }
        return;
    }
    csatWaAtualizar($row['id'], array($c['comentario'] => csatWaJuntarComentarioQ($row, $texto, $q), $c['comentario_em'] => 'now()'));
    csatWaGravarCsat($row['id']);
    $row = csatWaRecarregar($row);
    // comentário com cara de pedido novo: a pesquisa para e a conversa vai para o atendimento.
    // Na dúvida, vai para o atendimento: basta a IA OU as palavras-chave acharem pedido.
    $apos = csatWaConf('csat_wa_apos_comentario');          // auto | resolver | aberta
    $novoPedido = false;
    if ($apos === 'auto') {
        $i = csatWaConf('csat_wa_texto_livre') === 'ia' ? csatWaInterpretar($row, $texto, 'comentario', $q) : null;
        $novoPedido = ($i && $i['pedido']) || csatWaPareceNovoPedido($texto);
    }
    if ($novoPedido) {
        csatWaFinalizar($row, false, $txt['final']);
        return;
    }
    if ($q === 1 && csatWaP2Ativa()) {
        csatWaProxima($row, 1);
        return;
    }
    csatWaFinalizar($row, $apos !== 'aberta', $txt['final']);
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

    db()->exec("DELETE FROM auditoria.csat_wa_envios WHERE enviado_em < now() - interval '3 days'");

    // rede de segurança: conversa aberta com pesquisa pendurada (mensagem não tratada ou atendente retomou)
    $n['conferidas_abertas'] = csatWaConferirAbertas();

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

    // prazos: sem nota na validade; 2ª pergunta ou motivo sem resposta na validade; comentário que não veio no tempo
    $min = max(5, (int)conf('csat_wa_comentario_min', '30'));
    foreach (q("SELECT * FROM auditoria.csat_whatsapp
                WHERE (etapa = 'nota' AND enviado_em < now() - (? || ' hours')::interval)
                   OR (etapa IN ('motivo', 'nota2', 'motivo2') AND COALESCE(ultima_interacao_em, nota_em, enviado_em) < now() - (? || ' hours')::interval)
                   OR (etapa IN ('comentario', 'comentario2') AND COALESCE(ultima_interacao_em, motivo_em, nota_em) < now() - (? || ' minutes')::interval)
                ORDER BY id LIMIT 200", array($val, $val, $min)) as $r) {
        csatWaAtualizar($r['id'], $r['etapa'] === 'nota' ? array('etapa' => 'sem_resposta')
                                                        : array('etapa' => 'concluida', 'concluida_em' => 'now()'));
        if ($r['etapa'] !== 'nota') {
            csatWaNotaPrivada(csatWaRecarregar($r));
        }
        csatWaEtiquetar($r, false);
        if (csatWaConf('csat_wa_conversa_durante') === 'adiada') {
            csatWaReresolver(csatWaRecarregar($r), false);   // estava adiada: resolve de vez
        }
        $n['encerradas']++;
    }
    csatWaCorrigirEspelho();

    return $n['lembretes'] . ' lembrete(s), ' . $n['encerradas'] . ' encerrada(s), ' . $n['resolvidas'] . ' conferida(s), '
         . $n['conferidas_abertas'] . ' aberta(s) com pesquisa resolvida(s)';
}

/**
 * Rede de segurança (agendador): conversa com pesquisa aberta que está ABERTA no iTalk há alguns minutos.
 *  - Mensagem do cliente que não foi tratada (webhook falhou): trata agora.
 *  - Sem mensagem nova do cliente: alguém reabriu para atender. A pesquisa sai do caminho e a conversa fica com a equipe.
 * Nenhuma conversa fica adiada com assunto do cliente esperando, nem pesquisa aberta numa conversa em atendimento.
 */
function csatWaConferirAbertas()
{
    $n = 0;
    $rows = q("SELECT * FROM auditoria.csat_whatsapp WHERE conta_id = ? AND etapa IN " . csatWaEtapasSql() . "
               AND COALESCE(ultima_interacao_em, enviado_em) < now() - interval '3 minutes'
               AND NOT (resolver_pendente AND reresolver_ate > now())      -- ainda tentando adiar de novo: não é reabertura
               ORDER BY id LIMIT 50", array(csatWaConta()));
    foreach ($rows as $row) {
        list($c, $conv) = csatWaApi('GET', '/conversations/' . (int)$row['conversation_id'], null);
        $status = g($conv, 'status', g($conv, 'payload.status'));
        if ($c !== 200 || $status !== 'open') {
            continue;                                   // adiada/resolvida: tudo certo
        }
        list($c2, $ms) = csatWaApi('GET', '/conversations/' . (int)$row['conversation_id'] . '/messages', null);
        $lista = (array)g($ms, 'payload', array());
        $desde = strtotime($row['enviado_em']);
        $novas = array();
        foreach ($lista as $m) {
            $tipo = g($m, 'message_type');
            if (($tipo === 0 || $tipo === '0' || $tipo === 'incoming') && !g($m, 'private') && (int)g($m, 'created_at', 0) >= $desde
                && (int)g($m, 'id', 0) > (int)$row['ultima_msg_id']) {
                $novas[] = $m;
            }
        }
        if ($novas) {
            foreach ($novas as $m) {                    // trata na ordem, como se tivessem chegado pelo webhook
                csatWaAoMensagem(array('event' => 'message_created', 'account' => array('id' => (int)$row['conta_id']), 'id' => (int)g($m, 'id'),
                    'message_type' => 'incoming', 'private' => false, 'content' => (string)g($m, 'content', ''), 'sender' => g($m, 'sender'),
                    'conversation' => array('id' => (int)$row['conversation_id'], 'labels' => g($conv, 'labels', array()), 'inbox_id' => g($conv, 'inbox_id'))));
            }
        } else {
            csatWaAtualizar($row['id'], array('etapa' => 'interrompida', 'erro' => 'conversa reaberta sem resposta da pesquisa'));
            csatWaEtiquetar($row, false);
            csatWaDevolverConversa(csatWaRecarregar($row), false);
        }
        $n++;
    }
    return $n;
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
