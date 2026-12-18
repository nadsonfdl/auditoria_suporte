<?php
// Indicadores do OKR 2027 (regras do diretor, 18/12/2026): CSAT, AuditorIA, Qualidade (IA), Tempo médio de resolução e RPC.
// Base: auditoria.vw_okr (sql/18_okr_2027.sql). Depende de painel.php (q, q1, where) e notificar.php (conf).
// Compatível com PHP 5.6+

$GLOBALS['CLASSES_CSAT'] = array(
    'muito_satisfeito' => 'Muito Satisfeito',
    'satisfeito'       => 'Satisfeito',
    'insatisfeito'     => 'Insatisfeito',
    'nao_avaliavel'    => 'Sem pedido a avaliar',
);

/** Valor numérico de uma configuração do OKR (vazio ou inválido = padrão) */
function okrNum($chave, $padrao)
{
    $v = str_replace(',', '.', trim((string)conf($chave, '')));
    return is_numeric($v) ? (float)$v : (float)$padrao;
}

function okrAtivo()
{
    return conf('okr_ativo', '1') !== '0' && tabelaExiste('auditoria.vw_okr');
}

/** Número com 2 casas (regra 2027) */
function num2($n)
{
    return $n === null ? '—' : number_format((float)$n, 2, ',', '.');
}

/** Horas com 2 casas: "3,40 h" */
function horas2($h)
{
    return $h === null ? '—' : number_format((float)$h, 2, ',', '.') . ' h';
}

/** Porcentagem com 2 casas, ou null sem base */
function okrTaxa($a, $b)
{
    return (float)$b > 0 ? round(100.0 * (float)$a / (float)$b, 2) : null;
}

/**
 * Situação de um indicador frente à meta.
 * Retorna array(classe, texto): classe ok | fora | '' (sem número ou fora de meta por aviso).
 */
function okrMeta($valor, $meta, $maiorMelhor, $unidade, $semMeta)
{
    if ($valor === null || $semMeta) {
        return array('', '');
    }
    $d = round((float)$valor - (float)$meta, 2);
    $ok = $maiorMelhor ? $d >= 0 : $d <= 0;
    $txt = $ok ? 'Dentro da meta' : 'Fora da meta';
    if (abs($d) >= 0.005) {
        $txt .= ' · ' . ($d > 0 ? '+' : '−') . number_format(abs($d), 2, ',', '.') . $unidade;
    }
    return array($ok ? 'ok' : 'fora', $txt);
}

/** Todos os números dos 5 indicadores no período e filtros */
function okrIndicadores($F, $ini = null, $fim = null)
{
    $ini = $ini === null ? $F['ini'] : $ini;
    $fim = $fim === null ? $F['fim'] : $fim;
    $p = array();
    $w = where($F, $ini, $fim, $p);
    $metaTempo = okrNum('meta_okr_tempo_h', 3);
    $r = q1("SELECT
        count(*) FILTER (WHERE resolvida)                                                              AS encerradas,
        count(*) FILTER (WHERE no_universo)                                                            AS u_total,
        count(*) FILTER (WHERE no_universo AND fonte IN ('cliente', 'ia'))                             AS avaliados,
        count(*) FILTER (WHERE no_universo AND fonte = 'cliente')                                      AS a_cliente,
        count(*) FILTER (WHERE no_universo AND fonte = 'ia')                                           AS a_ia,
        count(*) FILTER (WHERE no_universo AND fonte = 'pendente')                                     AS pendentes,
        count(*) FILTER (WHERE no_universo AND fonte = 'pendente' AND NOT auditada)                    AS pendentes_ia,
        count(*) FILTER (WHERE no_universo AND fonte = 'nao_avaliavel')                                AS nao_avaliaveis,
        count(*) FILTER (WHERE resolvida AND dia_excluido)                                             AS em_dias_excluidos,
        count(*) FILTER (WHERE resolvida AND NOT dia_excluido AND retorno_em IS NOT NULL)              AS reabertos,
        count(*) FILTER (WHERE resolvida AND NOT dia_excluido AND NOT humano AND COALESCE(auditoria.cfg('okr_incluir_guta'), '0') <> '1') AS so_guta,
        count(*) FILTER (WHERE no_universo AND classe IN ('satisfeito', 'muito_satisfeito'))           AS positivos,
        count(*) FILTER (WHERE no_universo AND classe = 'muito_satisfeito')                            AS muito,
        count(*) FILTER (WHERE no_universo AND fonte = 'cliente' AND classe IN ('satisfeito', 'muito_satisfeito')) AS positivos_cliente,
        count(*) FILTER (WHERE no_universo AND fonte = 'ia' AND classe IN ('satisfeito', 'muito_satisfeito'))      AS positivos_ia,
        count(*) FILTER (WHERE no_universo AND fonte = 'ia' AND classe = 'muito_satisfeito')           AS muito_ia,
        count(*) FILTER (WHERE no_universo AND fonte = 'ia' AND classe = 'satisfeito')                 AS satisfeito_ia,
        count(*) FILTER (WHERE no_universo AND fonte = 'ia' AND classe = 'insatisfeito')               AS insatisfeito_ia,
        count(*) FILTER (WHERE no_universo AND calib_concorda IS NOT NULL)                             AS calib_aud_n,
        count(*) FILTER (WHERE no_universo AND calib_concorda)                                         AS calib_aud_ok,
        count(*) FILTER (WHERE no_universo AND humano AND NOT COALESCE(nao_avaliavel, false) AND q_nota IS NOT NULL) AS qa_n,
        round(avg(q_nota) FILTER (WHERE no_universo AND humano AND NOT COALESCE(nao_avaliavel, false)), 2)          AS qa_media,
        round(avg(q_tecnica) FILTER (WHERE no_universo AND humano AND NOT COALESCE(nao_avaliavel, false) AND q_nota IS NOT NULL), 2)      AS qa_tecnica,
        round(avg(q_cordialidade) FILTER (WHERE no_universo AND humano AND NOT COALESCE(nao_avaliavel, false) AND q_nota IS NOT NULL), 2) AS qa_cordialidade,
        round(avg(q_clareza) FILTER (WHERE no_universo AND humano AND NOT COALESCE(nao_avaliavel, false) AND q_nota IS NOT NULL), 2)      AS qa_clareza,
        count(*) FILTER (WHERE no_universo AND humano AND qa_versao < 2)                               AS qa_pendentes,
        count(*) FILTER (WHERE no_universo AND NOT COALESCE(nao_avaliavel, false) AND horas_resolucao IS NOT NULL) AS tempo_n,
        round(avg(horas_resolucao) FILTER (WHERE no_universo AND NOT COALESCE(nao_avaliavel, false)), 2)           AS tempo_media,
        round((percentile_cont(0.5) WITHIN GROUP (ORDER BY horas_resolucao) FILTER (WHERE no_universo AND NOT COALESCE(nao_avaliavel, false)))::numeric, 2) AS tempo_mediana,
        count(*) FILTER (WHERE no_universo AND NOT COALESCE(nao_avaliavel, false) AND horas_resolucao <= ?)        AS tempo_no_prazo,
        count(*) FILTER (WHERE no_universo AND NOT COALESCE(nao_avaliavel, false) AND encerramento_estimado)       AS tempo_estimados,
        count(*) FILTER (WHERE primeiro_contato AND auditada AND qa_versao >= 2 AND NOT nao_avaliavel)             AS rpc_base,
        count(*) FILTER (WHERE primeiro_contato AND auditada AND qa_versao >= 2 AND NOT nao_avaliavel AND retorno_em IS NULL
                         AND COALESCE(desfecho, '') NOT IN ('nao_resolvido', 'sem_resposta'))                      AS rpc_ok,
        count(*) FILTER (WHERE primeiro_contato AND auditada AND qa_versao >= 2 AND NOT nao_avaliavel AND retorno_em IS NOT NULL) AS rpc_retornos,
        count(*) FILTER (WHERE primeiro_contato AND auditada AND qa_versao >= 2 AND NOT nao_avaliavel AND retorno_em IS NULL
                         AND desfecho IN ('nao_resolvido', 'sem_resposta'))                                        AS rpc_sinal,
        count(*) FILTER (WHERE primeiro_contato AND (NOT auditada OR qa_versao < 2))                               AS rpc_pendentes
      FROM auditoria.vw_okr WHERE $w", array_merge(array($metaTempo), $p));

    $amin = okrNum('okr_amostra_min', 30);
    $out = array('dados' => $r, 'ini' => $ini, 'fim' => $fim);

    // ---- calibração da Qualidade (supervisora, às cegas)
    $pc = array();
    $wc = where($F, $ini, $fim, $pc);
    $tol = okrNum('okr_calib_qa_tolerancia', 10);
    $cq = q1("SELECT count(*) AS n, count(*) FILTER (WHERE abs(k.nota - k.ia_nota) <= ?) AS ok
              FROM auditoria.qa_calibracao k JOIN auditoria.vw_okr o ON o.conversa = k.conversation_id
              WHERE k.ia_nota IS NOT NULL AND $wc", array_merge(array($tol), $pc));
    $qaN = (int)$r['qa_n'];
    $precisa = $qaN > 0 ? (int)ceil($qaN * okrNum('okr_calib_qa_pct', 10) / 100.0) : 0;
    $concQa = okrTaxa($cq['ok'], $cq['n']);
    $out['calib_qa'] = array('n' => (int)$cq['n'], 'ok' => (int)$cq['ok'], 'precisa' => $precisa, 'concordancia' => $concQa,
                             'calibrada' => $precisa > 0 && (int)$cq['n'] >= $precisa && $concQa !== null && $concQa >= okrNum('okr_calib_qa_min', 90));

    // ---- calibração da AuditorIA (cliente × IA nos contatos com as duas vias)
    $concAud = okrTaxa($r['calib_aud_ok'], $r['calib_aud_n']);
    $out['calib_aud'] = array('n' => (int)$r['calib_aud_n'], 'ok' => (int)$r['calib_aud_ok'], 'concordancia' => $concAud,
                              'calibrada' => (int)$r['calib_aud_n'] >= $amin && $concAud !== null && $concAud >= okrNum('okr_calib_aud_min', 90));

    // ---- 1 CSAT (positivos ÷ avaliados; cobertura = avaliados ÷ universo)
    $csat = okrTaxa($r['positivos'], $r['avaliados']);
    $out['csat'] = array(
        'valor' => $csat, 'meta' => okrNum('meta_okr_csat', 92), 'n' => (int)$r['avaliados'],
        'encantamento' => okrTaxa($r['muito'], $r['avaliados']), 'meta_encantamento' => okrNum('meta_okr_encantamento', 40),
        'cobertura' => okrTaxa($r['avaliados'], (int)$r['u_total'] - (int)$r['nao_avaliaveis']),
        'so_cliente' => okrTaxa($r['positivos_cliente'], $r['a_cliente']),
        'pequena' => (int)$r['avaliados'] < $amin,
        'sob_calibracao' => (int)$r['a_ia'] > 0 && !$out['calib_aud']['calibrada'],
    );
    // ---- 2 AuditorIA
    $out['auditoria'] = array(
        'valor' => okrTaxa($r['positivos_ia'], $r['a_ia']), 'meta' => okrNum('meta_okr_auditoria', 92), 'n' => (int)$r['a_ia'],
        'pequena' => (int)$r['a_ia'] < $amin, 'sob_calibracao' => !$out['calib_aud']['calibrada'],
    );
    // ---- 3 Qualidade (escore médio 0–100)
    $out['qualidade'] = array(
        'valor' => $r['qa_media'] === null ? null : (float)$r['qa_media'], 'meta' => okrNum('meta_okr_qualidade', 85), 'n' => $qaN,
        'pequena' => $qaN < $amin, 'sob_calibracao' => !$out['calib_qa']['calibrada'],
    );
    // ---- 4 Tempo médio de resolução (horas úteis ou corridas)
    $out['tempo'] = array(
        'valor' => $r['tempo_media'] === null ? null : (float)$r['tempo_media'], 'meta' => okrNum('meta_okr_tempo_h', 3), 'n' => (int)$r['tempo_n'],
        'mediana' => $r['tempo_mediana'] === null ? null : (float)$r['tempo_mediana'],
        'no_prazo' => okrTaxa($r['tempo_no_prazo'], $r['tempo_n']), 'pequena' => (int)$r['tempo_n'] < $amin, 'sob_calibracao' => false,
        'uteis' => conf('okr_horas_uteis', '1') === '1',
    );
    // ---- 5 RPC (só fecha N dias depois do fim do período)
    $dias = (int)okrNum('okr_rpc_dias', 7);
    $out['rpc'] = array(
        'valor' => okrTaxa($r['rpc_ok'], $r['rpc_base']), 'meta' => okrNum('meta_okr_rpc', 80), 'n' => (int)$r['rpc_base'],
        'pequena' => (int)$r['rpc_base'] < $amin, 'sob_calibracao' => false, 'dias' => $dias,
        'provisorio' => strtotime($fim . ' +' . $dias . ' days') >= strtotime(date('Y-m-d')),
    );
    return $out;
}

/** Linhas da matriz cliente × IA (calibração da AuditorIA) */
function okrMatrizAuditoria($F)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    $m = array();
    foreach (q("SELECT classe_cliente AS c, aud_csat AS i, count(*) AS n FROM auditoria.vw_okr
                WHERE $w AND no_universo AND calib_concorda IS NOT NULL GROUP BY 1, 2", $p) as $x) {
        $m[$x['c']][$x['i']] = (int)$x['n'];
    }
    return $m;
}

/** Conversas em que a IA discordou do cliente (para conferir) */
function okrDiscordancias($F, $lim = 30)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    return q("SELECT o.conversa, o.dia, o.atendente, o.nota_cliente, o.classe_cliente, o.aud_csat, o.aud_csat_motivo, q.assunto
              FROM auditoria.vw_okr o LEFT JOIN auditoria.qa_conversas q ON q.conversation_id = o.conversa
              WHERE $w AND o.no_universo AND o.calib_concorda = false ORDER BY o.criada_em DESC LIMIT " . (int)$lim, $p);
}

/**
 * Amostra da calibração da Qualidade no período: sorteio estável (o mesmo para quem abrir a tela no mês),
 * só contatos com nota da IA. Retorna array(pendentes, conferidas).
 */
function okrAmostraQualidade($F, $precisa)
{
    $p = array();
    $w = where($F, $F['ini'], $F['fim'], $p);
    $base = "FROM auditoria.vw_okr o JOIN auditoria.qa_conversas q ON q.conversation_id = o.conversa
             WHERE $w AND o.no_universo AND o.humano AND NOT COALESCE(o.nao_avaliavel, false) AND o.q_nota IS NOT NULL";
    $conferidas = q("SELECT o.conversa, o.dia, o.atendente, q.assunto, o.q_nota, o.q_tecnica, o.q_cordialidade, o.q_clareza, q.q_graves,
                            k.tecnica, k.cordialidade, k.clareza, k.nota, k.ia_nota, k.usuario, k.comentario, k.criado_em
                     FROM auditoria.vw_okr o
                     JOIN auditoria.qa_calibracao k ON k.conversation_id = o.conversa
                     LEFT JOIN auditoria.qa_conversas q ON q.conversation_id = o.conversa
                     WHERE $w ORDER BY k.criado_em DESC", $p);
    $falta = max(0, (int)$precisa - count($conferidas));
    $pendentes = $falta > 0
        ? q("SELECT o.conversa, o.dia, o.atendente, q.assunto, q.resumo $base
             AND NOT EXISTS (SELECT 1 FROM auditoria.qa_calibracao x WHERE x.conversation_id = o.conversa)
             ORDER BY md5(o.conversa::text || ?) LIMIT " . (int)$falta, array_merge($p, array(substr($F['ini'], 0, 7))))
        : array();
    return array($pendentes, $conferidas);
}

/** Número de meta sem casas desnecessárias: 92 -> "92", 92.5 -> "92,5", 3.25 -> "3,25" */
function okrNumTxt($v)
{
    return rtrim(rtrim(number_format((float)$v, 2, ',', '.'), '0'), ',');
}

/** Depois de salvar as configurações: valores que entram em SQL (horário, dias, datas) ficam sempre válidos */
function okrNormalizarConfig()
{
    conf(null);
    foreach (array('okr_expediente_ini' => '08:00', 'okr_expediente_fim' => '18:00') as $k => $padrao) {
        $v = trim((string)conf($k, ''));
        if (preg_match('/^(\d{1,2}):(\d{2})/', $v, $m) && (int)$m[1] <= 23 && (int)$m[2] <= 59) {
            $v = sprintf('%02d:%02d', (int)$m[1], (int)$m[2]);
        } else {
            $v = $padrao;
        }
        confSalvar($k, $v);
    }
    $dias = array();
    foreach (preg_split('/[^0-9]+/', (string)conf('okr_expediente_dias', '')) as $x) {
        if ($x !== '' && (int)$x >= 1 && (int)$x <= 7) {
            $dias[(int)$x] = (int)$x;
        }
    }
    ksort($dias);
    confSalvar('okr_expediente_dias', $dias ? implode(',', $dias) : '1,2,3,4,5');
    $esc = trim((string)conf('okr_escala_inicio', ''));
    if ($esc !== '' && (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $esc) || !strtotime($esc))) {
        confSalvar('okr_escala_inicio', '');
    }
    if (!in_array(conf('okr_calib_aud_modo', ''), array('positivo', 'exata'), true)) {
        confSalvar('okr_calib_aud_modo', 'positivo');
    }
    foreach (array('okr_incluir_guta' => '0', 'okr_horas_uteis' => '1') as $k => $padrao) {
        if (!in_array(conf($k, ''), array('0', '1'), true)) {
            confSalvar($k, $padrao);
        }
    }
    conf(null);
}
