<?php
// Camada de dados e utilidades do painel de BI (public/painel.php)
// Compatível com PHP 5.6+

$GLOBALS['CATEGORIAS'] = array(
    'problema_nao_resolvido'      => 'Problema não resolvido',
    'demora_resposta'             => 'Demora na resposta',
    'erro_ou_bug_sistema'         => 'Erro / bug do sistema',
    'comunicacao_atendente'       => 'Comunicação do atendente',
    'informacao_incorreta'        => 'Informação incorreta',
    'transferencias_excessivas'   => 'Transferências excessivas',
    'insatisfacao_regra_ou_preco' => 'Regra / preço',
    'atendimento_ia_guta'         => 'Atendimento da Guta',
    'expectativa_do_cliente'      => 'Expectativa do cliente',
    'outro'                       => 'Outro',
);
$GLOBALS['RESPONSAVEIS'] = array(
    'atendente'       => 'Atendente',
    'produto_sistema' => 'Produto / sistema',
    'processo_regra'  => 'Processo / regra',
    'ia_guta'         => 'IA Guta',
    'cliente'         => 'Cliente',
    'indefinido'      => 'Indefinido',
);

function rotulo($mapa, $k)
{
    $m = $GLOBALS[$mapa];
    if ($k === null || $k === '') {
        return '—';
    }
    return isset($m[$k]) ? $m[$k] : ucfirst(str_replace('_', ' ', $k));
}

function h($s)
{
    return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
}

function num($n, $dec = 0)
{
    return $n === null ? '—' : number_format((float)$n, $dec, ',', '.');
}

function pct($n, $dec = 1)
{
    return $n === null ? '—' : number_format((float)$n, $dec, ',', '.') . '%';
}

function duracao($min)
{
    if ($min === null) {
        return '—';
    }
    $min = (float)$min;
    if ($min < 1) {
        return '< 1 min';
    }
    if ($min < 60) {
        return round($min) . ' min';
    }
    if ($min < 1440) {
        $h = floor($min / 60);
        $m = round($min - $h * 60);
        return $h . 'h' . ($m ? ' ' . $m . 'min' : '');
    }
    $d = floor($min / 1440);
    $h = round(($min - $d * 1440) / 60);
    return $d . 'd' . ($h ? ' ' . $h . 'h' : '');
}

function q($sql, $params = array())
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st->fetchAll();
}

function q1($sql, $params = array())
{
    $r = q($sql, $params);
    return $r ? $r[0] : array();
}

function notaCorte()
{
    $r = q1("SELECT auditoria.cfg('csat_nota_corte')::int AS c");
    return isset($r['c']) ? (int)$r['c'] : 2;
}

// ---------------------------------------------------------------- filtros

/** Lê os filtros da URL e calcula o período atual e o anterior (mesmo tamanho) */
function lerFiltros()
{
    $hoje = date('Y-m-d');
    $per  = isset($_GET['periodo']) ? (string)$_GET['periodo'] : '30';
    $ini  = isset($_GET['ini']) ? (string)$_GET['ini'] : '';
    $fim  = isset($_GET['fim']) ? (string)$_GET['fim'] : '';
    $valida = function ($d) {
        return (bool)preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) && strtotime($d);
    };

    if ($per === 'custom' && $valida($ini) && $valida($fim)) {
        if ($ini > $fim) {
            $t = $ini; $ini = $fim; $fim = $t;
        }
    } elseif ($per === 'tudo') {
        $r = q1("SELECT min(dia)::text AS d FROM auditoria.vw_painel_conversas");
        $ini = !empty($r['d']) ? $r['d'] : $hoje;
        $fim = $hoje;
    } else {
        if (!in_array($per, array('7', '30', '90'), true)) {
            $per = '30';
        }
        $fim = $hoje;
        $ini = date('Y-m-d', strtotime("-" . ((int)$per - 1) . " days"));
    }

    $dias   = (int)round((strtotime($fim) - strtotime($ini)) / 86400) + 1;
    $antFim = date('Y-m-d', strtotime($ini . ' -1 day'));
    $antIni = date('Y-m-d', strtotime($antFim . ' -' . ($dias - 1) . ' days'));

    return array(
        'periodo'   => $per,
        'ini'       => $ini, 'fim' => $fim, 'dias' => $dias,
        'ant_ini'   => $antIni, 'ant_fim' => $antFim,
        'atendente' => isset($_GET['atendente']) && ctype_digit((string)$_GET['atendente']) ? (int)$_GET['atendente'] : '',
        'time'      => isset($_GET['time']) && ctype_digit((string)$_GET['time']) ? (int)$_GET['time'] : '',
        'caixa'     => isset($_GET['caixa']) && ctype_digit((string)$_GET['caixa']) ? (int)$_GET['caixa'] : '',
        'grao'      => $dias <= 45 ? 'dia' : 'semana',
    );
}

/** WHERE comum às duas views do painel (dia + atendente/time/caixa) */
function where($F, $ini, $fim, &$params, $comPeriodo = true)
{
    $w = array('1=1');
    if ($comPeriodo) {
        $w[] = 'dia BETWEEN ?::date AND ?::date';
        $params[] = $ini;
        $params[] = $fim;
    }
    if ($F['atendente'] !== '') {
        $w[] = 'assignee_id = ?';
        $params[] = $F['atendente'];
    }
    if ($F['time'] !== '') {
        $w[] = 'team_id = ?';
        $params[] = $F['time'];
    }
    if ($F['caixa'] !== '') {
        $w[] = 'inbox_id = ?';
        $params[] = $F['caixa'];
    }
    return implode(' AND ', $w);
}

// ---------------------------------------------------------------- consultas

function kpisConversas($F, $ini, $fim)
{
    $p = array();
    $w = where($F, $ini, $fim, $p);
    return q1("SELECT count(*) AS conversas,
                      count(*) FILTER (WHERE resolvida) AS resolvidas,
                      count(*) FILTER (WHERE rastreada) AS rastreadas,
                      count(*) FILTER (WHERE rastreada AND resolvida_sem_reabrir) AS sem_reabrir,
                      COALESCE(sum(reaberturas), 0) AS reaberturas,
                      count(*) FILTER (WHERE assignee_id IS NULL) AS sem_atendente,
                      percentile_cont(0.5) WITHIN GROUP (ORDER BY primeira_resposta_min) AS mediana_1a
               FROM auditoria.vw_painel_conversas WHERE $w", $p);
}

function kpisCsat($F, $ini, $fim, $corte)
{
    $p = array($corte);
    $w = where($F, $ini, $fim, $p);
    return q1("SELECT count(*) AS respostas, avg(nota) AS media,
                      count(*) FILTER (WHERE nota >= 4) AS satisfeitos,
                      count(*) FILTER (WHERE nota <= ?) AS baixas
               FROM auditoria.vw_painel_csat WHERE $w", $p);
}

function pendentesAuditoria($F)
{
    $p = array();
    $w = where($F, null, null, $p, false);
    $r = q1("SELECT count(*) AS n FROM auditoria.vw_painel_csat WHERE status_auditoria = 'pendente' AND $w", $p);
    return isset($r['n']) ? (int)$r['n'] : 0;
}

function serieConversas($F)
{
    $g = $F['grao'];
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT $g::text AS b, count(*) AS conversas,
                     round(100.0 * count(*) FILTER (WHERE resolvida) / NULLIF(count(*), 0), 1) AS pct_resolvidas,
                     round(100.0 * count(*) FILTER (WHERE rastreada AND resolvida_sem_reabrir)
                           / NULLIF(count(*) FILTER (WHERE rastreada), 0), 1) AS pct_sem_reabrir,
                     round((percentile_cont(0.5) WITHIN GROUP (ORDER BY primeira_resposta_min))::numeric, 1) AS mediana_1a
              FROM auditoria.vw_painel_conversas WHERE $w GROUP BY 1 ORDER BY 1", $p);
}

function serieCsat($F)
{
    $g = $F['grao'];
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT $g::text AS b, round(avg(nota), 2) AS media, count(*) AS respostas
              FROM auditoria.vw_painel_csat WHERE $w GROUP BY 1 ORDER BY 1", $p);
}

function distribuicaoNotas($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    $r = q("SELECT nota, count(*) AS n FROM auditoria.vw_painel_csat WHERE $w AND nota BETWEEN 1 AND 5 GROUP BY 1", $p);
    $d = array(1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0);
    foreach ($r as $x) {
        $d[(int)$x['nota']] = (int)$x['n'];
    }
    return $d;
}

function mapaCalor($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    $r = q("SELECT dia_semana, hora, count(*) AS n FROM auditoria.vw_painel_conversas WHERE $w GROUP BY 1, 2", $p);
    $m = array();
    for ($d = 1; $d <= 7; $d++) {
        $m[$d] = array_fill(0, 24, 0);
    }
    foreach ($r as $x) {
        $m[(int)$x['dia_semana']][(int)$x['hora']] = (int)$x['n'];
    }
    return $m;
}

function porCaixa($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT COALESCE(caixa_entrada, '(sem caixa)') AS rotulo, count(*) AS n
              FROM auditoria.vw_painel_conversas WHERE $w GROUP BY 1 ORDER BY 2 DESC LIMIT 8", $p);
}

function porIA($F, $coluna)
{
    $coluna = $coluna === 'ia_responsavel' ? 'ia_responsavel' : 'ia_categoria';
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT $coluna AS k, count(*) AS n FROM auditoria.vw_painel_csat
              WHERE $w AND $coluna IS NOT NULL GROUP BY 1 ORDER BY 2 DESC", $p);
}

function ultimasAnalises($F, $lim = 6)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT auditoria_id, nota, atendente, ia_categoria, ia_responsavel, ia_gravidade, ia_motivo, respondido_em
              FROM auditoria.vw_painel_csat WHERE $w AND ia_motivo IS NOT NULL
              ORDER BY CASE ia_gravidade WHEN 'alta' THEN 0 WHEN 'media' THEN 1 ELSE 2 END, respondido_em DESC
              LIMIT " . (int)$lim, $p);
}

function rankingAtendentes($F, $corte)
{
    $p1 = array();
    $w1 = where($F, $F['ini'], $F['fim'], $p1);
    $p2 = array($corte);
    $w2 = where($F, $F['ini'], $F['fim'], $p2);
    return q("WITH c AS (
                SELECT assignee_id, count(*) AS conversas,
                       round(100.0 * count(*) FILTER (WHERE resolvida) / NULLIF(count(*), 0), 1) AS pct_resolvidas,
                       sum(reaberturas) AS reaberturas,
                       percentile_cont(0.5) WITHIN GROUP (ORDER BY primeira_resposta_min) AS mediana_1a
                FROM auditoria.vw_painel_conversas WHERE $w1 AND assignee_id IS NOT NULL GROUP BY 1
              ), s AS (
                SELECT assignee_id, count(*) AS respostas, round(avg(nota), 2) AS media,
                       count(*) FILTER (WHERE nota <= ?) AS baixas,
                       mode() WITHIN GROUP (ORDER BY ia_categoria) AS motivo
                FROM auditoria.vw_painel_csat WHERE $w2 AND assignee_id IS NOT NULL GROUP BY 1
              )
              SELECT COALESCE(c.assignee_id, s.assignee_id) AS id, a.name AS atendente,
                     COALESCE(c.conversas, 0) AS conversas, c.pct_resolvidas, COALESCE(c.reaberturas, 0) AS reaberturas,
                     c.mediana_1a, COALESCE(s.respostas, 0) AS respostas, s.media, COALESCE(s.baixas, 0) AS baixas, s.motivo
              FROM c FULL JOIN s ON s.assignee_id = c.assignee_id
              LEFT JOIN espelho.agents a ON a.id = COALESCE(c.assignee_id, s.assignee_id)
              ORDER BY conversas DESC", array_merge($p1, $p2));
}

function opcoes()
{
    return array(
        'atendentes' => q("SELECT id, name FROM espelho.agents ORDER BY name"),
        'times'      => q("SELECT id, name FROM espelho.teams ORDER BY name"),
        'caixas'     => q("SELECT id, name FROM espelho.inboxes WHERE auditoria.caixa_auditada(id) ORDER BY name"),
    );
}

// ---------------------------------------------------------------- fila de auditoria

function semanasFila()
{
    return q("SELECT semana_ref::text AS s, count(*) AS n,
                     count(*) FILTER (WHERE status = 'pendente') AS pend
              FROM auditoria.csat_auditoria WHERE auditoria.conversa_auditada(conversation_id) GROUP BY 1 ORDER BY 1 DESC");
}

function itensFila($semana, $status, $atendente)
{
    $w = array('1=1');
    $p = array();
    if ($semana !== '') {
        $w[] = 'q.semana_ref = ?::date';
        $p[] = $semana;
    }
    if ($status !== '') {
        $w[] = 'q.status = ?';
        $p[] = $status;
    }
    if ($atendente !== '') {
        $w[] = 'q.atendente_id = ?';
        $p[] = $atendente;
    }
    return q("SELECT f.*, q.atendente_id
              FROM auditoria.csat_auditoria q JOIN auditoria.vw_csat_fila f ON f.id = q.id
              WHERE " . implode(' AND ', $w) . "
              ORDER BY CASE q.status WHEN 'pendente' THEN 0 WHEN 'avaliado' THEN 1 ELSE 2 END,
                       CASE q.ia_gravidade WHEN 'alta' THEN 0 WHEN 'media' THEN 1 ELSE 2 END,
                       q.respondido_em DESC", $p);
}

function ultimaSync()
{
    $r = q1("SELECT max(atualizado_em) AS t FROM auditoria.sync_control");
    return !empty($r['t']) ? $r['t'] : null;
}

/** Inicial do nome (UTF-8, sem depender da extensão mbstring) */
function mb_substr_compat($s)
{
    return preg_match('/^./u', trim((string)$s), $m) ? strtoupper($m[0]) : '?';
}

// ---------------------------------------------------------------- CSV da fila (painel e e-mail ao pós-vendas)
function csvFila($rows)
{
    $out = fopen('php://temp', 'w+');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array('Semana', 'Respondido em', 'Nota', 'Cliente', 'Telefone', 'E-mail', 'Atendente', 'Link da conversa',
        'Comentário do cliente', 'Motivo (IA)', 'Categoria (IA)', 'Responsável (IA)', 'Gravidade (IA)', 'Sugestão (IA)',
        'Classificação do supervisor', 'Observação do supervisor', 'Supervisor', 'Status', 'Retorno do pós-vendas', 'Origem'), ';');
    foreach ($rows as $r) {
        fputcsv($out, array($r['semana_ref'], substr($r['respondido_em'], 0, 16), $r['nota'], $r['cliente'], $r['telefone'],
            $r['email_cliente'], $r['atendente'], $r['link_conversa'], $r['feedback_cliente'], $r['ia_motivo'],
            rotulo('CATEGORIAS', $r['ia_categoria']), rotulo('RESPONSAVEIS', $r['ia_responsavel']), $r['ia_gravidade'],
            $r['ia_sugestao'], rotulo('CATEGORIAS', $r['classificacao']), $r['observacao'], $r['supervisor'], $r['status'],
            isset($r['retorno_posvendas']) ? $r['retorno_posvendas'] : '',
            isset($r['origem']) && $r['origem'] === 'ia' ? 'Auditoria por IA (sem nota)' : 'Nota do cliente'), ';');
    }
    rewind($out);
    $csv = stream_get_contents($out);
    fclose($out);
    return $csv;
}

// ---------------------------------------------------------------- Guta (IA de atendimento)
// Definição provisória: conversa sem atendente humano atribuído = atendida só pela Guta.
function kpisGuta($F, $ini, $fim)
{
    $p = array();
    $w = where(array('atendente' => '', 'time' => $F['time'], 'caixa' => $F['caixa']), $ini, $fim, $p);
    return q1("SELECT count(*) AS conversas,
                      count(*) FILTER (WHERE assignee_id IS NULL) AS so_guta,
                      count(*) FILTER (WHERE assignee_id IS NULL AND resolvida) AS resolvidas_guta,
                      count(*) FILTER (WHERE assignee_id IS NOT NULL) AS com_humano
               FROM auditoria.vw_painel_conversas WHERE $w", $p);
}

function serieGuta($F)
{
    $g = $F['grao'];
    $p = array();
    $w = where(array('atendente' => '', 'time' => $F['time'], 'caixa' => $F['caixa']), $F['ini'], $F['fim'], $p);
    return q("SELECT $g::text AS b,
                     round(100.0 * count(*) FILTER (WHERE assignee_id IS NULL AND resolvida) / NULLIF(count(*), 0), 1) AS pct_guta,
                     round(100.0 * count(*) FILTER (WHERE assignee_id IS NOT NULL) / NULLIF(count(*), 0), 1) AS pct_humano
              FROM auditoria.vw_painel_conversas WHERE $w GROUP BY 1 ORDER BY 1", $p);
}

// ---------------------------------------------------------------- metas (semáforo)
/** Retorna array(classe, texto) — classe: ok | atencao | fora | '' (sem meta/valor) */
function semaforo($valor, $meta, $maiorMelhor, $fmtMeta)
{
    if ($valor === null || $meta === '' || $meta === null || !confLigado('metas_ativo')) {
        return array('', '');
    }
    $v = (float)$valor;
    $m = (float)$meta;
    $folga = abs($m) * 0.05;
    if ($maiorMelhor) {
        $cl = $v >= $m ? 'ok' : ($v >= $m - $folga ? 'atencao' : 'fora');
    } else {
        $cl = $v <= $m ? 'ok' : ($v <= $m + $folga ? 'atencao' : 'fora');
    }
    $txt = array('ok' => 'Dentro da meta', 'atencao' => 'Perto da meta', 'fora' => 'Fora da meta');
    return array($cl, $txt[$cl] . ' (' . $fmtMeta . ')');
}

// ---------------------------------------------------------------- pós-vendas
function kpisPosVendas()
{
    return q1("SELECT count(*) FILTER (WHERE status IN ('enviado','tratado')) AS enviados,
                      count(*) FILTER (WHERE status = 'tratado') AS tratados,
                      percentile_cont(0.5) WITHIN GROUP (ORDER BY extract(epoch FROM tratado_em - enviado_em) / 3600.0)
                        FILTER (WHERE status = 'tratado' AND enviado_em IS NOT NULL) AS horas_ate_tratar
               FROM auditoria.csat_auditoria WHERE auditoria.conversa_auditada(conversation_id)");
}

// ---------------------------------------------------------------- temas recorrentes
function temasAbertos($lim = 6)
{
    return q("SELECT * FROM auditoria.temas WHERE status IN ('aberto', 'issue_aberta') ORDER BY qtd DESC, ultimo_em DESC LIMIT " . (int)$lim);
}

function taxa($a, $b)
{
    return ((float)$b) > 0 ? 100.0 * (float)$a / (float)$b : null;
}

// ---------------------------------------------------------------- qualidade (IA em todas as conversas)
function kpisQa($F, $ini, $fim)
{
    $p = array();
    $w = where($F, $ini, $fim, $p);
    return q1("SELECT count(*) AS auditadas,
                      count(*) FILTER (WHERE resolvido = 'sim') AS resolvidas,
                      count(*) FILTER (WHERE resolvido = 'parcial') AS parciais,
                      count(*) FILTER (WHERE resolvido = 'nao') AS nao_resolvidas,
                      count(*) FILTER (WHERE resolvido IN ('sim','parcial','nao')) AS conclusivas,
                      round(avg(nota_qa), 1) AS nota_media,
                      count(*) FILTER (WHERE risco = 'alto') AS risco_alto,
                      count(*) FILTER (WHERE risco = 'alto' AND nota_csat IS NULL) AS risco_sem_nota,
                      count(*) FILTER (WHERE cliente_sem_resposta) AS sem_resposta,
                      count(*) FILTER (WHERE nota_csat IS NULL) AS sem_nota,
                      count(*) FILTER (WHERE sentimento_fim = 'negativo') AS termina_negativo,
                      count(*) FILTER (WHERE sentimento_inicio = 'negativo' AND sentimento_fim <> 'negativo') AS recuperados,
                      percentile_cont(0.5) WITHIN GROUP (ORDER BY maior_espera_min) AS espera_mediana,
                      count(*) FILTER (WHERE NOT teve_humano) AS so_guta,
                      count(*) FILTER (WHERE NOT teve_humano AND resolvido = 'sim') AS so_guta_resolvidas,
                      count(*) FILTER (WHERE teve_humano) AS com_humano,
                      count(*) FILTER (WHERE teve_humano AND resolvido = 'sim') AS com_humano_resolvidas,
                      count(*) FILTER (WHERE NOT teve_humano AND resolvido IN ('sim','parcial','nao')) AS so_guta_conclusivas,
                      count(*) FILTER (WHERE teve_humano AND resolvido IN ('sim','parcial','nao')) AS com_humano_conclusivas,
                      count(*) FILTER (WHERE resolvido = 'incerto') AS incertas
               FROM auditoria.vw_painel_qa WHERE $w", $p);
}

/** Conversas encerradas no período (denominador da cobertura da auditoria por IA) */
function encerradasPeriodo($F, $ini, $fim)
{
    $p = array();
    $w = where($F, $ini, $fim, $p);
    $r = q1("SELECT count(*) AS n FROM auditoria.vw_painel_conversas WHERE $w AND resolvida", $p);
    return (int)$r['n'];
}

function serieQa($F)
{
    $g = $F['grao'];
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT $g::text AS b, round(avg(nota_qa), 1) AS nota,
                     round(100.0 * count(*) FILTER (WHERE resolvido = 'sim') / NULLIF(count(*) FILTER (WHERE resolvido IN ('sim','parcial','nao')), 0), 1) AS pct_resolvido,
                     count(*) AS n, count(*) FILTER (WHERE resolvido IN ('sim','parcial','nao')) AS n_conc
              FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1 ORDER BY 1", $p);
}

function criteriosQa($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT e.key AS k, round(avg(e.value::numeric), 1) AS media, count(*) AS n
              FROM auditoria.vw_painel_qa v, jsonb_each_text(CASE WHEN jsonb_typeof(v.criterios) = 'object' THEN v.criterios ELSE '{}'::jsonb END) e
              WHERE $w AND e.value ~ '^[0-9.]+$' GROUP BY 1 ORDER BY 2", $p);
}

function falhasQa($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    $rows = q("SELECT f->>'criterio' AS k, count(*) AS n
              FROM auditoria.vw_painel_qa v, jsonb_array_elements(CASE WHEN jsonb_typeof(v.falhas) = 'array' THEN v.falhas ELSE '[]'::jsonb END) f
              WHERE $w GROUP BY 1", $p);
    // a IA às vezes devolve nomes fora da lista (ex.: "demora_resposta"): junta no critério certo ou em "Outras"
    $apelidos = array('demora_resposta' => 'agilidade', 'demora' => 'agilidade', 'tempo_resposta' => 'agilidade', 'empatia' => 'cordialidade',
                      'resolucao' => 'solucao', 'resolveu' => 'solucao', 'confirmacao_encerramento' => 'confirmacao', 'clareza_explicacao' => 'clareza');
    $soma = array();
    foreach ($rows as $r) {
        $k = strtolower(trim((string)$r['k']));
        if (!isset($GLOBALS['QA_CRITERIOS'][$k])) {
            $k = isset($apelidos[$k]) ? $apelidos[$k] : 'outras';
        }
        $soma[$k] = (isset($soma[$k]) ? $soma[$k] : 0) + (int)$r['n'];
    }
    arsort($soma);
    $out = array();
    foreach ($soma as $k => $n) {
        $out[] = array('k' => $k, 'n' => $n);
    }
    return array_slice($out, 0, 8);
}

function motivosContatoQa($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT motivo_contato AS k, count(*) AS n,
                     round(100.0 * count(*) FILTER (WHERE resolvido = 'sim') / NULLIF(count(*) FILTER (WHERE resolvido IN ('sim','parcial','nao')), 0), 0) AS pct_resolvido,
                     round(avg(nota_qa)) AS nota
              FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1 ORDER BY 2 DESC", $p);
}

function conversasEmRisco($F, $lim = 12)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT v.conversation_id, v.assunto, v.resumo, v.atendente, v.nota_qa, v.resolvido, v.risco, v.nota_csat,
                     v.cliente_sem_resposta, v.maior_espera_min, v.falhas, v.criada_em, v.teve_humano,
                     EXISTS (SELECT 1 FROM auditoria.csat_auditoria a WHERE a.conversation_id = v.conversation_id) AS na_fila
              FROM auditoria.vw_painel_qa v
              WHERE $w AND (v.risco = 'alto' OR v.resolvido = 'nao')
              ORDER BY (v.risco = 'alto') DESC, (v.nota_csat IS NULL) DESC, v.nota_qa ASC NULLS LAST, v.criada_em DESC
              LIMIT " . (int)$lim, $p);
}

function qaPorAtendente($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    $r = q("SELECT assignee_id AS id, count(*) AS auditadas, round(avg(nota_qa)) AS nota_qa,
                   round(100.0 * count(*) FILTER (WHERE resolvido = 'sim') / NULLIF(count(*) FILTER (WHERE resolvido IN ('sim','parcial','nao')), 0), 0) AS pct_real
            FROM auditoria.vw_painel_qa WHERE $w AND assignee_id IS NOT NULL GROUP BY 1", $p);
    $m = array();
    foreach ($r as $x) {
        $m[(int)$x['id']] = $x;
    }
    return $m;
}

/** Botão "i" que abre a explicação do indicador (textos em src/views/explicacoes.php) */
function explica($chave)
{
    return '<button type="button" class="explica" data-explica="' . h($chave) . '" aria-label="O que é este indicador?" aria-expanded="false">i</button>';
}

/** Etiqueta de meta (semáforo) com texto, nunca só cor */
function metaHtml($valor, $meta, $maiorMelhor, $fmtMeta)
{
    list($cl, $txt) = semaforo($valor, $meta, $maiorMelhor, 'meta ' . $fmtMeta);
    return $cl ? ' <span class="meta ' . $cl . '">' . h($txt) . '</span>' : '';
}

// ---------------------------------------------------------------- detalhamento das conversas auditadas
/** Filtros próprios da tela de conversas (além de período/atendente/time/caixa) */
function filtrosConversas()
{
    $ok = function ($k, $permitidos) {
        return isset($_GET[$k]) && in_array((string)$_GET[$k], $permitidos, true) ? (string)$_GET[$k] : '';
    };
    return array(
        'res'      => $ok('res', array('sim', 'parcial', 'nao', 'incerto')),
        'risco'    => $ok('risco', array('alto', 'medio', 'baixo')),
        'quem'     => $ok('quem', array('guta', 'humano')),
        'nota'     => $ok('nota', array('com', 'sem')),
        'semresp'  => $ok('semresp', array('1')),
        'validado' => $ok('validado', array('sim', 'nao', 'discorda')),
        'motivo'   => $ok('motivo', array_keys($GLOBALS['MOTIVOS_CONTATO'])),
        'falha'    => $ok('falha', array_keys($GLOBALS['CATEGORIAS'])),
        'desfecho' => $ok('desfecho', array_merge(array_keys($GLOBALS['DESFECHOS']), array('pendente'))),
        'msgs'     => $ok('msgs', array('0', '1', '2a3', '4mais')),
        'sit'      => $ok('sit', array_keys($GLOBALS['SITUACOES'])),
        'fech'     => $ok('fech', array_keys($GLOBALS['ENCERRAMENTOS'])),
        'amostra'  => $ok('amostra', array('1')),
        'resp'     => $ok('resp', array('ninguem', 'guta', 'humano')),
    );
}

function whereConversas($F, $X, &$p)
{
    $w = where($F, $F['ini'], $F['fim'], $p);
    if ($X['res'] !== '') { $w .= ' AND resolvido = ?'; $p[] = $X['res']; }
    if ($X['risco'] !== '') { $w .= ' AND risco = ?'; $p[] = $X['risco']; }
    if ($X['quem'] === 'guta') { $w .= ' AND NOT teve_humano'; }
    if ($X['quem'] === 'humano') { $w .= ' AND teve_humano'; }
    if ($X['nota'] === 'com') { $w .= ' AND nota_csat IS NOT NULL'; }
    if ($X['nota'] === 'sem') { $w .= ' AND nota_csat IS NULL'; }
    if ($X['semresp'] === '1') { $w .= ' AND cliente_sem_resposta'; }
    if ($X['validado'] === 'sim') { $w .= ' AND humano_resolvido IS NOT NULL'; }
    if ($X['validado'] === 'nao') { $w .= ' AND humano_resolvido IS NULL'; }
    if ($X['validado'] === 'discorda') { $w .= ' AND humano_resolvido IS NOT NULL AND humano_resolvido <> resolvido_ia'; }
    if ($X['motivo'] !== '') { $w .= ' AND motivo_contato = ?'; $p[] = $X['motivo']; }
    if ($X['falha'] !== '') { $w .= " AND categoria_falha = ? AND resolvido IN ('nao','parcial')"; $p[] = $X['falha']; }
    if ($X['desfecho'] === 'pendente') { $w .= ' AND desfecho IS NULL'; }
    elseif ($X['desfecho'] !== '') { $w .= ' AND desfecho = ?'; $p[] = $X['desfecho']; }
    $msgs = array('0' => 'COALESCE(msgs_cliente,0) = 0', '1' => 'msgs_cliente = 1', '2a3' => 'msgs_cliente BETWEEN 2 AND 3', '4mais' => 'msgs_cliente >= 4');
    if ($X['msgs'] !== '') { $w .= ' AND ' . $msgs[$X['msgs']]; }
    if ($X['resp'] === 'ninguem') { $w .= ' AND COALESCE(msgs_atendente,0) = 0 AND COALESCE(msgs_bot,0) = 0'; }
    if ($X['resp'] === 'guta') { $w .= ' AND NOT teve_humano AND COALESCE(msgs_bot,0) > 0'; }
    if ($X['resp'] === 'humano') { $w .= ' AND teve_humano'; }
    if ($X['resp'] !== '') { $w .= ' AND COALESCE(msgs_cliente,0) > 0'; }
    if ($X['sit'] !== '') { $w .= ' AND situacao = ?'; $p[] = $X['sit']; }
    if ($X['fech'] !== '') { $w .= ' AND ' . sqlEncerramento() . ' = ?'; $p[] = $X['fech']; }
    if ($X['amostra'] === '1') { $w .= ' AND humano_resolvido IS NULL'; }
    return $w;
}

function listaConversas($F, $X, $pagina, $porPagina)
{
    $p = array();
    $w = whereConversas($F, $X, $p);
    $tot = q1("SELECT count(*) AS n FROM auditoria.vw_painel_qa WHERE $w", $p);
    if ($X['amostra'] === '1') {
        // amostra ao acaso (estável durante a semana, para duas pessoas conferirem as mesmas), só as ainda não conferidas
        $rows = q("SELECT * FROM auditoria.vw_painel_qa WHERE $w ORDER BY md5(conversation_id::text || to_char(now(), 'IYYY-IW')) LIMIT 10", $p);
        return array(count($rows), $rows);
    }
    $rows = q("SELECT * FROM auditoria.vw_painel_qa WHERE $w ORDER BY criada_em DESC
               LIMIT " . (int)$porPagina . " OFFSET " . (int)(($pagina - 1) * $porPagina), $p);
    return array((int)$tot['n'], $rows);
}

/** Decomposição do veredito: total, por quem atendeu, por assunto e motivos de não resolução */
function decomposicaoQa($F, $X)
{
    $p = array();
    $w = whereConversas($F, $X, $p);
    $res = q("SELECT resolvido AS k, count(*) AS n FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1", $p);
    $quem = q("SELECT CASE WHEN teve_humano THEN 'humano' ELSE 'guta' END AS quem, resolvido AS k, count(*) AS n
               FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1, 2", $p);
    $assunto = q("SELECT motivo_contato AS m, resolvido AS k, count(*) AS n FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1, 2", $p);
    $falhas = q("SELECT categoria_falha AS k, count(*) AS n FROM auditoria.vw_painel_qa
                 WHERE $w AND resolvido IN ('nao','parcial') AND categoria_falha IS NOT NULL GROUP BY 1 ORDER BY 2 DESC LIMIT 8", $p);
    $nota = q("SELECT CASE WHEN nota_csat IS NULL THEN 'sem' WHEN nota_csat >= 4 THEN 'boa' ELSE 'baixa' END AS g, resolvido AS k, count(*) AS n
               FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1, 2", $p);
    // o que aconteceu (desfecho detalhado pela IA; NULL = ainda não relida)
    $desf = q("SELECT COALESCE(desfecho, 'pendente') AS d, resolvido AS k, count(*) AS n FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1, 2", $p);
    // fatos objetivos das conversas que ficaram fora da conta (não dependem da IA)
    $pi = $p;
    $fora = q1("SELECT count(*) AS total,
                       count(*) FILTER (WHERE COALESCE(msgs_cliente,0) = 0) AS m0,
                       count(*) FILTER (WHERE msgs_cliente = 1) AS m1,
                       count(*) FILTER (WHERE msgs_cliente BETWEEN 2 AND 3) AS m2a3,
                       count(*) FILTER (WHERE msgs_cliente >= 4) AS m4mais,
                       count(*) FILTER (WHERE COALESCE(msgs_cliente,0) > 0 AND COALESCE(msgs_atendente,0) = 0 AND COALESCE(msgs_bot,0) = 0) AS r_ninguem,
                       count(*) FILTER (WHERE COALESCE(msgs_cliente,0) > 0 AND NOT teve_humano AND COALESCE(msgs_bot,0) > 0) AS r_guta,
                       count(*) FILTER (WHERE COALESCE(msgs_cliente,0) > 0 AND teve_humano) AS r_humano,
                       count(*) FILTER (WHERE COALESCE(msgs_cliente,0) > 0) AS com_msg,
                       count(*) FILTER (WHERE cliente_sem_resposta) AS sem_resposta,
                       count(*) FILTER (WHERE COALESCE(duracao_min,0) < 5) AS curtas
                FROM auditoria.vw_painel_qa WHERE $w AND resolvido = 'incerto'", $pi);
    $agrupa = function ($rows, $chave) {
        $o = array();
        foreach ($rows as $r) {
            $g = $r[$chave];
            if (!isset($o[$g])) {
                $o[$g] = array('sim' => 0, 'parcial' => 0, 'nao' => 0, 'incerto' => 0, 'total' => 0);
            }
            $o[$g][$r['k']] = (int)$r['n'];
            $o[$g]['total'] += (int)$r['n'];
        }
        return $o;
    };
    $t = $agrupa(array_map(function ($r) { $r['g'] = 'todas'; return $r; }, $res), 'g');
    $assuntos = $agrupa($assunto, 'm');
    uasort($assuntos, function ($a, $b) { return $b['total'] - $a['total']; });
    return array(
        'total'    => isset($t['todas']) ? $t['todas'] : array('sim' => 0, 'parcial' => 0, 'nao' => 0, 'incerto' => 0, 'total' => 0),
        'quem'     => $agrupa($quem, 'quem'),
        'assuntos' => $assuntos,
        'falhas'   => $falhas,
        'nota'     => $agrupa($nota, 'g'),
        'desfechos' => $agrupa($desf, 'd'),
        'fora'     => $fora,
    );
}

/** Minutos sem interação a partir dos quais o encerramento conta como "por falta de interação" */
function minInatividade()
{
    return max(1, (int)conf('qa_min_inatividade', '10'));
}

/** Expressão SQL do tipo de encerramento (chaves de $ENCERRAMENTOS) */
function sqlEncerramento()
{
    $n = minInatividade();
    return "(CASE WHEN fatos_em IS NULL THEN 'pendente' WHEN encerrado_tipo IS NULL THEN 'desconhecido'
                  WHEN encerrado_tipo = 'atendente' AND COALESCE(silencio_min, 0) < $n THEN 'atend_rapido'
                  WHEN encerrado_tipo = 'atendente' THEN 'atend_inativ' ELSE encerrado_tipo END)";
}

/**
 * Situações (o que aconteceu) com: quantas, como contam no indicador, quantas fechadas por falta de interação
 * e a conferência humana (quantas conferidas e quantas a IA acertou).
 */
function situacoesQa($F, $X)
{
    $X['sit'] = '';
    $X['amostra'] = '';
    $p = array();
    $w = whereConversas($F, $X, $p);
    $n = minInatividade();
    $rows = q("SELECT situacao AS s, count(*) AS total,
                      count(*) FILTER (WHERE resolvido = 'sim') AS sim, count(*) FILTER (WHERE resolvido = 'parcial') AS parcial,
                      count(*) FILTER (WHERE resolvido = 'nao') AS nao, count(*) FILTER (WHERE resolvido = 'incerto') AS incerto,
                      count(*) FILTER (WHERE silencio_min >= $n) AS inativ,
                      count(*) FILTER (WHERE fatos_em IS NOT NULL) AS com_fatos,
                      round(percentile_cont(0.5) WITHIN GROUP (ORDER BY silencio_min)::numeric, 0) AS silencio_med
               FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1", $p);
    $p2 = array();
    $w2 = whereConversas($F, $X, $p2);
    $conf = q("SELECT situacao_ia AS s, count(*) AS n,
                      count(*) FILTER (WHERE situacao = situacao_ia AND humano_resolvido = resolvido_ia) AS acerto
               FROM auditoria.vw_painel_qa WHERE $w2 AND humano_resolvido IS NOT NULL GROUP BY 1", $p2);
    $out = array();
    foreach ($rows as $r) {
        $out[$r['s']] = $r + array('conferidas' => 0, 'acerto' => 0);
    }
    foreach ($conf as $c) {
        if (isset($out[$c['s']])) {
            $out[$c['s']]['conferidas'] = (int)$c['n'];
            $out[$c['s']]['acerto'] = (int)$c['acerto'];
        }
    }
    return $out;
}

/** Como as conversas foram encerradas */
function encerramentosQa($F, $X)
{
    $X['fech'] = '';
    $X['amostra'] = '';
    $p = array();
    $w = whereConversas($F, $X, $p);
    $o = array();
    foreach (q("SELECT " . sqlEncerramento() . " AS k, count(*) AS n, round(percentile_cont(0.5) WITHIN GROUP (ORDER BY silencio_min)::numeric, 0) AS med
                FROM auditoria.vw_painel_qa WHERE $w GROUP BY 1", $p) as $r) {
        $o[$r['k']] = $r;
    }
    return $o;
}

/** Planilha (CSV para Excel) da lista filtrada, com o link de cada conversa no iTalk */
function csvConversas($F, $X)
{
    $X['amostra'] = '';
    $p = array();
    $w = whereConversas($F, $X, $p);
    $rows = q("SELECT * FROM auditoria.vw_painel_qa WHERE $w ORDER BY criada_em DESC LIMIT 20000", $p);
    $base = rtrim(conf('italk_url'), '/') . '/app/accounts/' . (int)cfg('account_id') . '/conversations/';
    $rotRes = array('sim' => 'Resolvida', 'parcial' => 'Em parte', 'nao' => 'Não resolvida', 'incerto' => 'Fora da conta');
    $f = fopen('php://temp', 'w+');
    fwrite($f, "\xEF\xBB\xBF");
    fputcsv($f, array('Conversa', 'Link no iTalk', 'Data', 'Situação', 'Conta no indicador como', 'Conferida por', 'Atendente', 'Só a Guta',
                      'Assunto', 'Motivo', 'Mensagens do cliente', 'Última mensagem de', 'Cliente visualizou a última resposta',
                      'Encerrada por', 'Minutos sem interação até encerrar', 'Nota do cliente', 'Qualidade (IA)', 'Resumo da IA'), ';');
    foreach ($rows as $r) {
        $sit = isset($GLOBALS['SITUACOES'][$r['situacao']]) ? $GLOBALS['SITUACOES'][$r['situacao']][0] : $r['situacao'];
        $vis = $r['ultima_resp_status'] === 'read' ? 'sim' : ($r['ultima_resp_status'] === 'delivered' ? 'não (entregue)' : ($r['ultimo_quem'] === 'suporte' ? 'canal não informa' : ''));
        fputcsv($f, array($r['conversation_id'], $base . $r['conversation_id'], date('d/m/Y H:i', strtotime($r['criada_em'])), $sit,
                          isset($rotRes[$r['resolvido']]) ? $rotRes[$r['resolvido']] : '', $r['validado_por'] ? $r['validado_por'] : '',
                          $r['atendente'], ($r['teve_humano'] === false || $r['teve_humano'] === 'f') ? 'sim' : 'não',
                          $r['assunto'], rotulo('MOTIVOS_CONTATO', $r['motivo_contato']), $r['msgs_cliente'],
                          $r['ultimo_quem'] === 'cliente' ? 'cliente' : ($r['ultimo_quem'] === 'suporte' ? 'suporte' : ''), $vis,
                          $r['encerrado_nome'], $r['silencio_min'] === null ? '' : str_replace('.', ',', (string)$r['silencio_min']),
                          $r['nota_csat'], $r['nota_qa'], $r['resumo']), ';');
    }
    rewind($f);
    $csv = stream_get_contents($f);
    fclose($f);
    return $csv;
}

/** Andamento da releitura das conversas antigas (preenche o desfecho) */
function releituraQa()
{
    return q1("SELECT count(*) FILTER (WHERE desfecho IS NULL AND resolvido IS NOT NULL AND tentativas < 3) AS pendentes,
                      count(*) FILTER (WHERE fatos_em IS NULL AND resolvido IS NOT NULL) AS sem_fatos,
                      count(*) FILTER (WHERE desfecho IS NULL AND resolvido IS NOT NULL AND tentativas >= 3) AS travadas,
                      count(*) FILTER (WHERE resolvido IS NOT NULL) AS total
               FROM auditoria.qa_conversas WHERE auditoria.conversa_auditada(conversation_id)");
}

/** Precisão da IA medida pelas validações humanas */
function precisaoIa()
{
    return q1("SELECT count(*) AS n, count(*) FILTER (WHERE humano_resolvido = ia_resolvido) AS concorda,
                      count(*) FILTER (WHERE ia_resolvido IN ('nao','parcial') AND humano_resolvido = 'sim') AS ia_dura,
                      count(*) FILTER (WHERE ia_resolvido = 'sim' AND humano_resolvido IN ('nao','parcial')) AS ia_branda
               FROM auditoria.qa_validacao");
}

// ---------------------------------------------------------------- atualização do banco pelo painel
// Para servidores sem psql/terminal: aplica os sql/*.sql (todos idempotentes) com a conexão do próprio painel.
function sqlArquivos()
{
    $l = glob(dirname(__DIR__) . '/sql/*.sql');
    sort($l);
    return $l;
}

function sqlAssinatura()
{
    $s = '';
    foreach (sqlArquivos() as $f) {
        $s .= file_get_contents($f);
    }
    return md5($s);
}

/** true quando os arquivos sql/ mudaram desde a última aplicação registrada */
function sqlPendente()
{
    static $r = null;
    if ($r === null) {
        try {
            $v = db()->query("SELECT valor FROM auditoria.config WHERE chave = 'sql_assinatura'")->fetchColumn();
            $r = ($v !== sqlAssinatura());
        } catch (Exception $e) {
            $r = true;
        }
    }
    return $r;
}

function sqlUltimaAplicacao()
{
    try {
        $v = db()->query("SELECT valor FROM auditoria.config WHERE chave = 'sql_aplicado_em'")->fetchColumn();
        return $v ? $v : null;
    } catch (Exception $e) {
        return null;
    }
}

function tabelaExiste($nome)
{
    $st = db()->prepare('SELECT to_regclass(?) IS NOT NULL');
    $st->execute(array($nome));
    $v = $st->fetchColumn();
    return $v === true || $v === 't' || $v === 1 || $v === '1';
}

/** Aplica os arquivos em ordem; para no primeiro erro. Retorna lista de array(arquivo, ok, erro). */
function aplicarSql()
{
    $pdo = db();
    $res = array();
    foreach (sqlArquivos() as $f) {
        // cada arquivo numa transação: se algo falhar no meio, nada daquele arquivo fica pela metade
        try {
            $pdo->beginTransaction();
            $pdo->exec(file_get_contents($f));
            $pdo->commit();
            $res[] = array(basename($f), true, '');
        } catch (Exception $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $res[] = array(basename($f), false, $e->getMessage());
            return $res;
        }
    }
    $up = $pdo->prepare("INSERT INTO auditoria.config (chave, valor) VALUES (?, ?) ON CONFLICT (chave) DO UPDATE SET valor = EXCLUDED.valor");
    $up->execute(array('sql_assinatura', sqlAssinatura()));
    $up->execute(array('sql_aplicado_em', date('Y-m-d H:i:s')));
    return $res;
}

// ---------------------------------------------------------------- tela Pesquisa (pesquisa no WhatsApp)

/**
 * Conta mostrada na tela Pesquisa: a conta onde a pesquisa está rodando (Configurações > Pesquisa no WhatsApp).
 * Em teste (outra conta) a tela mostra os dados do teste com aviso; o CSAT, os Atendentes e a fila seguem só com a conta da auditoria.
 */
function contaPesquisa()
{
    return function_exists('csatWaConta') ? csatWaConta() : (int)cfg('account_id');
}

/** WHERE da tela Pesquisa: filtros comuns + a conta da pesquisa */
function wherePesquisa($F, $ini, $fim, &$p)
{
    $w = where($F, $ini, $fim, $p);
    $p[] = contaPesquisa();
    return $w . ' AND conta_id = ?'
         . ' AND vw_painel_pesquisa.id NOT IN (SELECT id FROM auditoria.csat_whatsapp WHERE auditoria.telefone_teste(telefone))';
}

function kpisPesquisa($F, $ini, $fim, $corte)
{
    $p = array($corte);
    $w = wherePesquisa($F, $ini, $fim, $p);
    return q1("SELECT count(*) FILTER (WHERE etapa <> 'erro') AS enviadas,
                      count(*) FILTER (WHERE rating IS NOT NULL) AS respondidas,
                      count(*) FILTER (WHERE rating >= 4) AS satisfeitos,
                      count(*) FILTER (WHERE rating <= ?) AS baixas,
                      round(avg(rating), 2) AS media,
                      count(*) FILTER (WHERE comentario IS NOT NULL OR comentario2 IS NOT NULL) AS comentarios,
                      count(*) FILTER (WHERE nota_origem LIKE 'texto%') AS escritas,
                      count(*) FILTER (WHERE motivo IS NOT NULL) AS com_motivo,
                      count(*) FILTER (WHERE motivo_sistema) AS sistema,
                      count(*) FILTER (WHERE etapa = 'sem_resposta') AS sem_resposta,
                      count(*) FILTER (WHERE etapa = 'interrompida') AS interrompidas,
                      count(*) FILTER (WHERE etapa IN ('nota', 'motivo', 'comentario', 'nota2', 'motivo2', 'comentario2')) AS em_andamento,
                      count(rating2) AS respondidas2,
                      round(avg(rating2), 2) AS media2,
                      count(*) FILTER (WHERE rating2 >= 4) AS satisfeitos2,
                      count(*) FILTER (WHERE rating2 <= 3) AS baixas2,
                      count(*) FILTER (WHERE comentario2 IS NOT NULL) AS comentarios2,
                      count(*) FILTER (WHERE etapa = 'erro') AS erros,
                      count(*) FILTER (WHERE rating IS NOT NULL AND teve_lembrete) AS pelo_lembrete
               FROM auditoria.vw_painel_pesquisa WHERE $w", $p);
}

function seriePesquisa($F)
{
    $g = $F['grao'];
    $p = array();
    $w = wherePesquisa($F, $F['ini'], $F['fim'], $p);
    return q("SELECT $g::text AS b, count(*) FILTER (WHERE etapa <> 'erro') AS enviadas, count(rating) AS respondidas,
                     round(100.0 * count(*) FILTER (WHERE rating >= 4) / NULLIF(count(rating), 0), 1) AS pct_satisfeitos
              FROM auditoria.vw_painel_pesquisa WHERE $w GROUP BY 1 ORDER BY 1", $p);
}

function distribuicaoPesquisa($F)
{
    $p = array();
    $w = wherePesquisa($F, $F['ini'], $F['fim'], $p);
    return q("SELECT COALESCE(nota_titulo, nota) AS titulo, rating, count(*) AS n,
                     count(*) FILTER (WHERE nota_origem LIKE 'texto%') AS escritas
              FROM auditoria.vw_painel_pesquisa WHERE $w AND rating IS NOT NULL
              GROUP BY 1, 2 ORDER BY 2 DESC, 3 DESC", $p);
}

/** 2ª pergunta (sistema/solução): distribuição das notas */
function distribuicaoPesquisa2($F)
{
    $p = array();
    $w = wherePesquisa($F, $F['ini'], $F['fim'], $p);
    return q("SELECT nota2_titulo AS titulo, rating2 AS rating, count(*) AS n
              FROM auditoria.vw_painel_pesquisa WHERE $w AND rating2 IS NOT NULL
              GROUP BY 1, 2 ORDER BY 2 DESC, 3 DESC", $p);
}

/** Motivos declarados pelo cliente (um atendimento pode ter mais de um: "A; B"). $col = motivo (1ª) ou motivo2 (2ª) */
function motivosPesquisa($F, $col = 'motivo')
{
    $col = $col === 'motivo2' ? 'motivo2' : 'motivo';
    $p = array();
    $w = wherePesquisa($F, $F['ini'], $F['fim'], $p);
    return q("SELECT trim(m) AS motivo, count(*) AS n
              FROM auditoria.vw_painel_pesquisa, unnest(string_to_array($col, ';')) AS m
              WHERE $w AND $col IS NOT NULL AND trim(m) <> '' GROUP BY 1 ORDER BY 2 DESC", $p);
}

function pesquisaPorAtendente($F, $corte)
{
    $p = array($corte);
    $w = wherePesquisa($F, $F['ini'], $F['fim'], $p);
    return q("SELECT assignee_id AS id, COALESCE(atendente, max(agente_nome), 'Sem atendente') AS atendente,
                     count(*) FILTER (WHERE etapa <> 'erro') AS enviadas, count(rating) AS respondidas,
                     round(100.0 * count(rating) / NULLIF(count(*) FILTER (WHERE etapa <> 'erro'), 0), 1) AS taxa,
                     round(100.0 * count(*) FILTER (WHERE rating >= 4) / NULLIF(count(rating), 0), 1) AS pct_satisfeitos,
                     round(avg(rating), 2) AS media,
                     count(*) FILTER (WHERE rating <= ? AND NOT motivo_sistema) AS baixas,
                     count(*) FILTER (WHERE motivo_sistema) AS sistema,
                     mode() WITHIN GROUP (ORDER BY split_part(motivo, ';', 1)) FILTER (WHERE motivo IS NOT NULL AND NOT motivo_sistema) AS motivo,
                     round(avg(rating2), 2) AS media2
              FROM auditoria.vw_painel_pesquisa WHERE $w GROUP BY assignee_id, atendente
              ORDER BY enviadas DESC", $p);
}

/** Respostas com motivo ou comentário, mais recentes primeiro. $so = 'baixas' | 'comentarios' | '' */
function respostasPesquisa($F, $so, $corte, $lim = 40)
{
    $p = array();
    $w = wherePesquisa($F, $F['ini'], $F['fim'], $p);
    if ($so === 'baixas') {
        $w .= ' AND rating <= ' . (int)$corte;
    } elseif ($so === 'comentarios') {
        $w .= ' AND (comentario IS NOT NULL OR comentario2 IS NOT NULL)';
    } elseif ($so === 'sistema') {
        $w .= ' AND rating2 <= 3';
    } else {
        $w .= ' AND (comentario IS NOT NULL OR motivo IS NOT NULL OR comentario2 IS NOT NULL OR motivo2 IS NOT NULL)';
    }
    return q("SELECT * FROM auditoria.vw_painel_pesquisa WHERE $w AND (rating IS NOT NULL OR rating2 IS NOT NULL)
              ORDER BY respondido_em DESC NULLS LAST LIMIT " . (int)$lim, $p);
}

function csvPesquisa($F)
{
    $p = array();
    $w = wherePesquisa($F, $F['ini'], $F['fim'], $p);
    $rows = q("SELECT * FROM auditoria.vw_painel_pesquisa WHERE $w ORDER BY enviado_em", $p);
    $base = rtrim(conf('italk_url'), '/') . '/app/accounts/' . contaPesquisa() . '/conversations/';
    $ETAPA = array('nota' => 'aguardando nota', 'motivo' => 'aguardando motivo', 'comentario' => 'aguardando comentário',
                   'nota2' => 'aguardando nota do sistema', 'motivo2' => 'aguardando motivo do sistema', 'comentario2' => 'aguardando comentário do sistema', 'concluida' => 'concluída',
                   'sem_resposta' => 'sem resposta', 'interrompida' => 'cliente mudou de assunto', 'erro' => 'erro no envio');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, array('Enviada em', 'Respondida em', 'Conversa', 'Link', 'Cliente', 'Atendente', 'Situação', 'Nota', 'Nota (1-5)', 'Como respondeu',
                        'Motivo', 'Problema do sistema', 'Comentário', 'Sistema/solução', 'Sistema (1-5)', 'Motivo (sistema)', 'Comentário (sistema)'), ';');
    foreach ($rows as $r) {
        fputcsv($out, array(
            date('d/m/Y H:i', strtotime($r['enviado_em'])), $r['respondido_em'] ? date('d/m/Y H:i', strtotime($r['respondido_em'])) : '',
            $r['conversation_id'], $base . (int)$r['conversation_id'], $r['contato_nome'], $r['atendente'] ? $r['atendente'] : $r['agente_nome'],
            isset($ETAPA[$r['etapa']]) ? $ETAPA[$r['etapa']] : $r['etapa'], $r['nota_titulo'], $r['rating'],
            $r['rating'] === null ? '' : (strpos((string)$r['nota_origem'], 'texto') === 0 ? 'escreveu' : 'botão'),
            $r['motivo'], ($r['motivo_sistema'] === true || $r['motivo_sistema'] === 't') ? 'sim' : '', $r['comentario'],
            $r['nota2_titulo'], $r['rating2'], $r['motivo2'], $r['comentario2'],
        ), ';');
    }
    fclose($out);
}
