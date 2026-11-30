<?php
// Auditoria de qualidade por IA em todas as conversas encerradas (com ou sem nota do cliente).
// Depende de lib.php, ia.php, notificar.php (conf). Compatível com PHP 5.6+

$GLOBALS['QA_CRITERIOS'] = array(
    'entendimento'  => 'Entendeu o pedido',
    'solucao'       => 'Resolveu de fato',
    'clareza'       => 'Explicou com clareza',
    'confirmacao'   => 'Confirmou antes de encerrar',
    'agilidade'     => 'Respondeu sem demora',
    'cordialidade'  => 'Cordialidade e empatia',
    'proatividade'  => 'Proatividade',
);
$GLOBALS['MOTIVOS_CONTATO'] = array(
    'duvida_uso'        => 'Dúvida de uso',
    'erro_sistema'      => 'Erro no sistema',
    'nota_fiscal'       => 'Nota fiscal',
    'financeiro'        => 'Financeiro / cobrança',
    'acesso_login'      => 'Acesso e login',
    'agenda'            => 'Agenda',
    'prontuario'        => 'Prontuário / atendimento',
    'configuracao'      => 'Configuração',
    'integracao'        => 'Integração',
    'solicitacao'       => 'Pedido de alteração',
    'outro'             => 'Outro',
);

// O que aconteceu de fato na conversa (mais detalhado que o veredito sim/parcial/nao/incerto).
// Os três últimos não são atendimento a resolver: ficam fora da conta da resolução real.
$GLOBALS['DESFECHOS'] = array(
    'resolvido_confirmado'  => array('Cliente confirmou a solução', 'O cliente disse que deu certo ou agradeceu confirmando que resolveu.'),
    'resolvido_sem_retorno' => array('Recebeu a solução e não respondeu', 'O suporte deu uma resposta que resolve o pedido, mas o cliente não voltou para confirmar.'),
    'aguardando_cliente'    => array('Explicou o problema e sumiu antes da solução', 'O cliente contou o problema, mas parou de responder antes de chegar à solução (ex.: o suporte pediu um dado, print ou teste).'),
    'encaminhado'           => array('Encaminhado para outra área', 'Virou chamado, foi para o desenvolvimento ou outro setor; não terminou resolvido na conversa.'),
    'nao_resolvido'         => array('Atendido, mas ficou sem solução', 'O suporte respondeu, mas não resolveu, resolveu errado ou o cliente continuou com o problema.'),
    'sem_resposta'          => array('Cliente ficou sem resposta', 'O cliente fez um pedido real e ninguém respondeu, ou a última mensagem dele ficou sem retorno.'),
    'so_cumprimento'        => array('Só mandou um cumprimento e sumiu', 'Mandou "bom dia", "olá" ou algo sem pedido e não voltou.'),
    'nao_e_atendimento'     => array('Não era atendimento', 'Notificação automática (GitHub, Google, sistemas), propaganda, newsletter ou mensagem enviada por engano.'),
    'sem_mensagem_cliente'  => array('Sem mensagem do cliente', 'A conversa não tem nenhuma mensagem do cliente (contato iniciado pela empresa ou só eventos do sistema).'),
    'indefinido'            => array('Sem classificação', 'A IA não informou o que aconteceu.'),
);
// Situações mostradas ao diretor: o desfecho da IA cruzado com os fatos das mensagens (função SQL auditoria.situacao)
$GLOBALS['SITUACOES'] = array(
    'resolvido_confirmado' => array('Cliente confirmou a solução', 'Disse que deu certo ou agradeceu confirmando.'),
    'solucao_visualizada'  => array('Recebeu a solução, visualizou e não respondeu', 'O iTalk registrou que o cliente leu a última resposta do suporte.'),
    'solucao_sem_retorno'  => array('Recebeu a solução e não respondeu', 'Sem confirmação de leitura: o canal não informa ou a mensagem não foi lida.'),
    'explicou_e_sumiu'     => array('Explicou o problema e sumiu antes da solução', 'Contou o problema, mas parou de responder antes de resolver (ex.: o suporte pediu um print).'),
    'encaminhado'          => array('Encaminhado para outra área', 'Virou chamado ou foi para o desenvolvimento ou outro setor.'),
    'nao_resolvido'        => array('Atendido, mas ficou sem solução', 'O suporte respondeu, mas o problema continuou.'),
    'sem_resposta'         => array('Cliente ficou sem resposta', 'Fez um pedido real e ninguém respondeu, ou a última mensagem dele ficou sem retorno.'),
    'so_cumprimento'       => array('Só mandou um cumprimento e sumiu', '"Bom dia", "olá" e mais nada. Identificado pelas mensagens ou pela IA.'),
    'nao_e_atendimento'    => array('Não era atendimento', 'Notificação automática, propaganda ou mensagem por engano.'),
    'sem_mensagem_cliente' => array('Sem mensagem do cliente', 'Contato iniciado pela empresa ou só eventos do sistema.'),
    'em_analise'           => array('Ainda em análise pela IA', 'Auditada antes deste detalhamento; a IA está relendo.'),
);
$GLOBALS['ENCERRAMENTOS'] = array(
    'atend_rapido' => 'Atendente encerrou logo após a última mensagem',
    'atend_inativ' => 'Atendente encerrou por falta de interação',
    'automacao'    => 'Encerrada pela automação',
    'bot'          => 'Encerrada pela Guta',
    'desconhecido' => 'Não foi possível identificar quem encerrou',
    'pendente'     => 'Fatos ainda sendo levantados',
);
$GLOBALS['DESFECHOS_FORA'] = array('so_cumprimento', 'nao_e_atendimento', 'sem_mensagem_cliente');

/** true se o texto é só cumprimento ("bom dia", "olá, tudo bem?"), sem pedido */
function soCumprimento($t)
{
    $t = strtolower(strtr((string)$t, array('á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
                                           'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ç' => 'c')));
    $t = preg_replace('/[^a-z ]+/', ' ', $t);
    $palavras = array('bom', 'boa', 'bons', 'dia', 'dias', 'tarde', 'tardes', 'noite', 'noites', 'oi', 'oii', 'oie', 'ola', 'opa', 'eai', 'e', 'ai',
                      'tudo', 'bem', 'td', 'tranquilo', 'joia', 'como', 'vai', 'pessoal', 'gente', 'suporte', 'equipe', 'alguem', 'ae', 'alo', 'hello', 'hi');
    $sobra = trim(preg_replace('/\b(' . implode('|', $palavras) . ')\b/', ' ', $t));
    return trim($t) !== '' && $sobra === '';
}

/** Métricas e fatos objetivos tirados das mensagens (sem IA) */
function metricasConversa($msgs)
{
    $m = array('msgs_cliente' => 0, 'msgs_atendente' => 0, 'msgs_bot' => 0, 'teve_humano' => false,
               'maior_espera_min' => 0.0, 'cliente_sem_resposta' => false, 'duracao_min' => 0.0,
               'ultimo_quem' => null, 'ultima_resp_status' => null, 'so_cumprimento' => false,
               'encerrado_tipo' => null, 'encerrado_nome' => null, 'silencio_min' => null);
    $esperaDesde = null;
    $primeira = null;
    $ultima = null;
    $ultimoQuem = null;
    $soOi = true;
    $fechou = null;
    foreach ($msgs as $x) {
        $tipo = (int)g($x, 'message_type', 0);
        $t = strtotime(ts(g($x, 'created_at')));
        if ($tipo === 2) {                              // evento do sistema: procura quem encerrou
            if ($t && preg_match('/(?:resolved|resolvida)\s+(?:by|por|pelo|pela)\s+(.+)$/iu', trim((string)g($x, 'content', '')), $mm)) {
                $fechou = array($t, trim($mm[1]));
            }
            continue;
        }
        if (g($x, 'private') || g($x, 'content_type') === 'input_csat' || !$t) {
            continue;                                   // notas internas e pesquisa não contam
        }
        $primeira = $primeira === null ? $t : min($primeira, $t);
        $ultima = $ultima === null ? $t : max($ultima, $t);
        if ($tipo === 0) {
            $m['msgs_cliente']++;
            if (g($x, 'attachments') || !soCumprimento(g($x, 'content', ''))) {
                $soOi = false;
            }
            if ($esperaDesde === null) {
                $esperaDesde = $t;
            }
            $ultimoQuem = 'cliente';
        } else {
            $st = strtolower((string)g($x, 'sender.type', g($x, 'sender_type', '')));
            $bot = $tipo === 3 || strpos($st, 'bot') !== false || strpos($st, 'captain') !== false || strpos($st, 'assistant') !== false;
            if ($bot) {
                $m['msgs_bot']++;
            } else {
                $m['msgs_atendente']++;
                $m['teve_humano'] = true;
            }
            if ($esperaDesde !== null) {
                $m['maior_espera_min'] = max($m['maior_espera_min'], ($t - $esperaDesde) / 60.0);
                $esperaDesde = null;
            }
            $ultimoQuem = 'suporte';
            $m['ultima_resp_status'] = g($x, 'status') ? strtolower((string)g($x, 'status')) : null;
        }
    }
    $m['cliente_sem_resposta'] = $ultimoQuem === 'cliente';
    $m['ultimo_quem'] = $ultimoQuem;
    if ($ultimoQuem !== 'suporte') {
        $m['ultima_resp_status'] = null;
    }
    $m['so_cumprimento'] = $m['msgs_cliente'] > 0 && $soOi;
    $m['duracao_min'] = $primeira !== null ? ($ultima - $primeira) / 60.0 : 0.0;
    $m['maior_espera_min'] = round($m['maior_espera_min'], 1);
    $m['duracao_min'] = round($m['duracao_min'], 1);
    if ($fechou) {
        $nome = $fechou[1];
        $m['encerrado_nome'] = mb_cortar($nome, 80);
        $m['encerrado_tipo'] = preg_match('/automation|system|sistema|automa|inactiv|inativ/i', $nome) ? 'automacao'
                             : (preg_match('/guta|bot|captain|assistente|assistant/i', $nome) ? 'bot' : 'atendente');
        if ($ultima !== null && $fechou[0] >= $ultima) {
            $m['silencio_min'] = round(($fechou[0] - $ultima) / 60.0, 1);
        }
    }
    return $m;
}

/** Colunas de fatos para gravar a partir das métricas */
function colunasFatos($met)
{
    $b = function ($v) { return $v === null ? null : ($v ? 'true' : 'false'); };
    return array(
        'ultimo_quem'        => g($met, 'ultimo_quem'),
        'ultima_resp_status' => g($met, 'ultima_resp_status'),
        'so_cumprimento'     => isset($met['so_cumprimento']) ? $b($met['so_cumprimento']) : null,
        'encerrado_tipo'     => g($met, 'encerrado_tipo'),
        'encerrado_nome'     => g($met, 'encerrado_nome'),
        'silencio_min'       => g($met, 'silencio_min'),
        'fatos_em'           => isset($met['msgs_cliente']) ? gmdate('c') : null,
    );
}

/** Levanta os fatos objetivos das conversas já auditadas que ainda não os têm (só API do iTalk, sem IA) */
function processarFatos($limite = 150)
{
    if (!confLigado('qa_ativo')) {
        return 0;
    }
    $ok = 0;
    foreach (q("SELECT conversation_id AS id FROM auditoria.qa_conversas WHERE fatos_em IS NULL AND resolvido IS NOT NULL AND auditoria.conversa_auditada(conversation_id)
                ORDER BY analisado_em DESC LIMIT " . (int)$limite) as $c) {
        $id = (int)$c['id'];
        try {
            $met = metricasConversa(buscarMensagens($id));
            $cols = array_merge(array('conversation_id' => $id, 'msgs_cliente' => $met['msgs_cliente'], 'msgs_atendente' => $met['msgs_atendente'],
                                      'msgs_bot' => $met['msgs_bot'], 'teve_humano' => $met['teve_humano'] ? 'true' : 'false',
                                      'cliente_sem_resposta' => $met['cliente_sem_resposta'] ? 'true' : 'false'), colunasFatos($met));
            upsert('auditoria.qa_conversas', $cols, 'conversation_id');
            $ok++;
        } catch (Exception $e) {
            // conversa apagada ou API fora: marca para não travar a fila
            db()->prepare("UPDATE auditoria.qa_conversas SET fatos_em = now() WHERE conversation_id = ?")->execute(array($id));
        }
    }
    return $ok;
}

function promptQualidade()
{
    $crit = array();
    foreach (array_keys($GLOBALS['QA_CRITERIOS']) as $k) {
        $crit[] = "    \"$k\": 0";
    }
    $crit = implode(",\n", $crit) . "\n";
    $motivos = implode(' | ', array_keys($GLOBALS['MOTIVOS_CONTATO']));
    $listaCrit = array();
    foreach ($GLOBALS['QA_CRITERIOS'] as $k => $v) {
        $listaCrit[] = "$k ($v)";
    }
    $listaCrit = implode(', ', $listaCrit);
    $cats = implode(' | ', array_keys($GLOBALS['CATEGORIAS']));
    return <<<TXT
Você é auditor de qualidade do suporte de uma empresa de software para clínicas (sistema iGUT).
Vai receber a transcrição de um atendimento já encerrado (pode envolver a IA "Guta" e atendentes humanos) e algumas métricas objetivas.
A maioria dos clientes NÃO responde a pesquisa de satisfação: seu papel é identificar falhas e riscos mesmo sem nota.

Responda SOMENTE com JSON válido (sem comentários), neste formato:
{
  "desfecho": "resolvido_sem_retorno",
  "resolvido": "sim",
  "nota_qa": 0,
  "criterios": {
$crit  },
  "falhas": [ {"criterio": "solucao", "descricao": "o que faltou, em 1 frase", "trecho": "trecho curto da conversa"} ],
  "sentimento_inicio": "neutro",
  "sentimento_fim": "neutro",
  "risco": "baixo",
  "motivo_contato": "duvida_uso",
  "assunto": "assunto do pedido em até 8 palavras",
  "categoria_falha": "outro",
  "responsavel": "indefinido",
  "resumo": "2 frases: o que o cliente queria e como terminou"
}

Valores permitidos:
- desfecho (o que aconteceu de fato, escolha UM): resolvido_confirmado | resolvido_sem_retorno | aguardando_cliente | encaminhado | nao_resolvido | sem_resposta | so_cumprimento | nao_e_atendimento
    resolvido_confirmado: o cliente confirmou que deu certo.
    resolvido_sem_retorno: a resposta resolve o pedido, mas o cliente não confirmou.
    aguardando_cliente: o cliente explicou o problema, mas parou de responder antes de chegar à solução (o suporte pediu dado, print ou teste, ou ainda estava verificando).
    encaminhado: virou chamado, foi para desenvolvimento ou outro setor, sem solução na conversa.
    nao_resolvido: houve atendimento, mas o problema continuou ou a resposta não resolvia.
    sem_resposta: o cliente fez um pedido real e ficou sem resposta (ninguém respondeu, ou a última mensagem dele ficou sem retorno).
    so_cumprimento: o cliente só cumprimentou ("bom dia", "olá") ou não disse o que queria, e não voltou.
    nao_e_atendimento: notificação automática (GitHub, Google, outros sistemas), propaganda, newsletter, mensagem por engano ou destinada a outra pessoa; não é pedido de suporte ao sistema iGUT.
- resolvido: sim | parcial | nao | incerto. O problema do cliente foi resolvido DE FATO na conversa?
- nota_qa: 0 a 100, qualidade geral do atendimento.
- criterios: nota de 0 a 10 para cada um: $listaCrit.
- falhas[].criterio: um dos critérios acima.
- sentimento_inicio e sentimento_fim: positivo | neutro | negativo.
- risco: baixo | medio | alto. Risco de o cliente estar insatisfeito ou cancelar.
- motivo_contato: $motivos
- categoria_falha (principal falha; "outro" se não houver): $cats
- responsavel pela falha: atendente | ia_guta | produto_sistema | processo_regra | cliente | indefinido

Regras:
- Se o desfecho for so_cumprimento ou nao_e_atendimento: "resolvido" = "incerto", "risco" = "baixo" e "falhas" vazio (não há pedido a resolver).
- Se o desfecho for sem_resposta: "resolvido" = "nao".
- "resolvido": "sim" só se houver evidência de solução (cliente confirma, ou a resposta resolve claramente o pedido). Encerrar sem confirmar NÃO é resolver.
- Se a última mensagem foi do cliente e ficou sem resposta, isso é uma falha grave de "confirmacao" ou "agilidade".
- Em conversa só com a Guta, avalie os critérios sobre a Guta.
- Seja justo e específico. "falhas" vazio se o atendimento foi bom. Português do Brasil.
TXT;
}

/**
 * Audita um lote: primeiro as conversas encerradas ainda não analisadas; se sobrar espaço no lote e
 * "qa_reclassificar" estiver ligado, relê as já auditadas que ainda não têm o desfecho detalhado
 * (incertas primeiro). Retorna quantas foram auditadas com sucesso.
 */
function processarQualidade($limite = null)
{
    if (!confLigado('qa_ativo') || !cfg('ia_api_key') || !cfg('ia_model')) {
        return 0;
    }
    $lote = $limite !== null ? (int)$limite : max(1, (int)conf('qa_lote', '15'));
    $pct  = max(1, min(100, (int)conf('qa_amostra_pct', '100')));
    $dias = max(1, (int)conf('qa_dias', '30'));
    $conv = q("SELECT c.id FROM espelho.conversations c
               LEFT JOIN auditoria.qa_conversas q ON q.conversation_id = c.id
               WHERE c.status = 'resolved' AND c.created_at >= now() - (?::int * interval '1 day') AND auditoria.caixa_auditada(c.inbox_id)
                 AND (c.id % 100) < ? AND (q.conversation_id IS NULL OR (q.resolvido IS NULL AND q.tentativas < 3))
               ORDER BY c.last_activity_at DESC LIMIT $lote", array($dias, $pct));
    $ok = 0;
    foreach ($conv as $c) {
        $ok += auditarConversa((int)$c['id'], false) ? 1 : 0;
    }
    $resta = $lote - count($conv);
    if ($resta > 0 && confLigado('qa_reclassificar')) {
        $velhas = q("SELECT conversation_id AS id FROM auditoria.qa_conversas
                     WHERE desfecho IS NULL AND resolvido IS NOT NULL AND tentativas < 3 AND auditoria.conversa_auditada(conversation_id)
                     ORDER BY (resolvido = 'incerto') DESC, (resolvido = 'nao') DESC, analisado_em DESC LIMIT " . (int)$resta);
        foreach ($velhas as $c) {
            $ok += auditarConversa((int)$c['id'], true) ? 1 : 0;
        }
    }
    if ($ok && confLigado('qa_para_fila')) {
        enviarRiscosParaFila();
    }
    return $ok;
}

/** Lê e audita uma conversa. Na releitura ($releitura), uma falha não apaga a análise anterior. */
function auditarConversa($id, $releitura)
{
    $met = array();
    try {
        $msgs = buscarMensagens($id);
        $met  = metricasConversa($msgs);
        if ($met['msgs_cliente'] === 0) {         // conversa sem mensagem do cliente: nada a auditar
            gravarQa($id, $met, array('resolvido' => 'incerto', 'desfecho' => 'sem_mensagem_cliente', 'resumo' => 'Conversa sem mensagens do cliente.', 'risco' => 'baixo'), null);
            return false;
        }
        $usuario = "MÉTRICAS: mensagens do cliente {$met['msgs_cliente']}, do atendente {$met['msgs_atendente']}, da IA/bot {$met['msgs_bot']}; "
                 . "maior espera do cliente " . duracaoTexto($met['maior_espera_min']) . "; "
                 . ($met['cliente_sem_resposta'] ? 'a ÚLTIMA mensagem foi do cliente e ficou SEM RESPOSTA; ' : '')
                 . "duração " . duracaoTexto($met['duracao_min']) . ".\n\nTRANSCRIÇÃO:\n" . transcricao($msgs);
        $d = jsonIA(chamarIA(promptQualidade(), $usuario));
        if (!is_array($d) || !g($d, 'resolvido')) {
            throw new RuntimeException('IA não devolveu JSON válido');
        }
        gravarQa($id, $met, $d, null);
        usleep(300000);
        return true;
    } catch (Exception $e) {
        if ($releitura) {
            db()->prepare("UPDATE auditoria.qa_conversas SET tentativas = tentativas + 1 WHERE conversation_id = ?")->execute(array($id));
        } else {
            gravarQa($id, $met, array(), $e->getMessage());
        }
        return false;
    }
}

function duracaoTexto($min)
{
    return $min < 60 ? round($min) . ' min' : round($min / 60, 1) . ' h';
}

function normEnum($v, $permitidos, $padrao)
{
    $v = strtolower(trim((string)$v));
    return in_array($v, $permitidos, true) ? $v : $padrao;
}

function gravarQa($id, $met, $d, $erro)
{
    $crit = array();
    foreach (array_keys($GLOBALS['QA_CRITERIOS']) as $k) {
        $v = g($d, 'criterios.' . $k);
        if ($v !== null && is_numeric($v)) {
            $crit[$k] = max(0, min(10, (int)round($v)));
        }
    }
    $falhas = array();
    foreach ((array)g($d, 'falhas', array()) as $f) {
        if (is_array($f) && g($f, 'descricao')) {
            $falhas[] = array('criterio' => (string)g($f, 'criterio', ''), 'descricao' => mb_cortar(g($f, 'descricao'), 300), 'trecho' => mb_cortar(g($f, 'trecho', ''), 200));
        }
    }
    $nota = g($d, 'nota_qa');
    $s = array('positivo', 'neutro', 'negativo');
    // desfecho e veredito precisam contar a mesma história
    $desfecho  = $erro ? null : normEnum(g($d, 'desfecho'), array_keys($GLOBALS['DESFECHOS']), 'indefinido');
    $resolvido = $erro ? null : normEnum(g($d, 'resolvido'), array('sim', 'parcial', 'nao', 'incerto'), 'incerto');
    $risco     = $erro ? null : normEnum(g($d, 'risco'), array('baixo', 'medio', 'alto'), 'baixo');
    if (in_array($desfecho, $GLOBALS['DESFECHOS_FORA'], true)) {
        $resolvido = 'incerto';
        $risco = 'baixo';
        $falhas = array();
    } elseif ($desfecho === 'sem_resposta' && $resolvido === 'incerto') {
        $resolvido = 'nao';
    }
    upsert('auditoria.qa_conversas', array(
        'conversation_id'      => $id,
        'analisado_em'         => gmdate('c'),
        'modelo'               => cfg('ia_provider') . ':' . cfg('ia_model'),
        'msgs_cliente'         => g($met, 'msgs_cliente'),
        'msgs_atendente'       => g($met, 'msgs_atendente'),
        'msgs_bot'             => g($met, 'msgs_bot'),
        'teve_humano'          => isset($met['teve_humano']) ? ($met['teve_humano'] ? 'true' : 'false') : null,
        'maior_espera_min'     => g($met, 'maior_espera_min'),
        'cliente_sem_resposta' => isset($met['cliente_sem_resposta']) ? ($met['cliente_sem_resposta'] ? 'true' : 'false') : null,
        'duracao_min'          => g($met, 'duracao_min'),
        'ultimo_quem'          => g($met, 'ultimo_quem'),
        'ultima_resp_status'   => g($met, 'ultima_resp_status'),
        'so_cumprimento'       => isset($met['so_cumprimento']) ? ($met['so_cumprimento'] ? 'true' : 'false') : null,
        'encerrado_tipo'       => g($met, 'encerrado_tipo'),
        'encerrado_nome'       => g($met, 'encerrado_nome'),
        'silencio_min'         => g($met, 'silencio_min'),
        'fatos_em'             => isset($met['msgs_cliente']) ? gmdate('c') : null,
        'resolvido'            => $resolvido,
        'desfecho'             => $desfecho,
        'nota_qa'              => $erro || $nota === null || !is_numeric($nota) ? null : max(0, min(100, (int)round($nota))),
        'criterios'            => $erro ? null : j((object)$crit), // sempre objeto JSON ({} se vazio, nunca [])
        'falhas'               => $erro ? null : j($falhas),
        'sentimento_inicio'    => $erro ? null : normEnum(g($d, 'sentimento_inicio'), $s, 'neutro'),
        'sentimento_fim'       => $erro ? null : normEnum(g($d, 'sentimento_fim'), $s, 'neutro'),
        'risco'                => $risco,
        'motivo_contato'       => $erro ? null : normEnum(g($d, 'motivo_contato'), array_keys($GLOBALS['MOTIVOS_CONTATO']), 'outro'),
        'assunto'              => $erro ? null : mb_cortar(g($d, 'assunto', ''), 120),
        'resumo'               => $erro ? null : mb_cortar(g($d, 'resumo', ''), 600),
        'categoria_falha'      => $erro ? null : normEnum(g($d, 'categoria_falha'), array_keys($GLOBALS['CATEGORIAS']), 'outro'),
        'json'                 => $erro ? null : j($d),
        'erro'                 => $erro ? mb_cortar($erro, 500) : null,
    ), 'conversation_id');
    if ($erro) {
        db()->prepare("UPDATE auditoria.qa_conversas SET tentativas = tentativas + 1 WHERE conversation_id = ?")->execute(array($id));
    }
}

/** Conversas com risco alto, sem nota do cliente, entram na fila de auditoria do supervisor (origem IA) */
function enviarRiscosParaFila()
{
    return db()->exec("
      INSERT INTO auditoria.csat_auditoria (csat_id, origem, conversation_id, rating, feedback_cliente, atendente_id, contato_id,
                                            respondido_em, semana_ref, ia_motivo, ia_categoria, ia_responsavel, ia_gravidade,
                                            ia_resumo, ia_evidencias, ia_sugestao, ia_confianca, ia_analisado_em)
      SELECT NULL, 'ia', q.conversation_id, NULL, NULL, c.assignee_id, c.contact_id,
             c.last_activity_at, date_trunc('week', c.last_activity_at AT TIME ZONE 'America/Sao_Paulo')::date,
             COALESCE((q.falhas->0->>'descricao'), q.resumo), q.categoria_falha, q.json->>'responsavel', 'alta',
             q.resumo, (SELECT string_agg(f->>'trecho', E'\n') FROM jsonb_array_elements(CASE WHEN jsonb_typeof(q.falhas) = 'array' THEN q.falhas ELSE '[]'::jsonb END) f WHERE f->>'trecho' <> ''),
             NULL, NULL, q.analisado_em
      FROM auditoria.qa_conversas q
      JOIN espelho.conversations c ON c.id = q.conversation_id
      WHERE q.risco = 'alto' AND auditoria.caixa_auditada(c.inbox_id)
        AND NOT EXISTS (SELECT 1 FROM espelho.csat s WHERE s.conversation_id = q.conversation_id)
        AND NOT EXISTS (SELECT 1 FROM auditoria.csat_auditoria a WHERE a.conversation_id = q.conversation_id)
        AND c.last_activity_at >= auditoria.cfg('csat_inicio')::date
    ");
}
