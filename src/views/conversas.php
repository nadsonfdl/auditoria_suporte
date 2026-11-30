<?php
$ROT_RES = array('sim' => 'Resolvida', 'parcial' => 'Em parte', 'nao' => 'Não resolvida', 'incerto' => 'Fora da conta');
$CHAVES_X = array('res', 'risco', 'quem', 'nota', 'semresp', 'validado', 'motivo', 'falha', 'desfecho', 'msgs', 'resp', 'sit', 'fech', 'amostra', 'pg');
// grupos do "o que aconteceu", na ordem em que aparecem
$GRUPOS_DESF = array(
    'Resolvidas'                    => array('resolvido_confirmado', 'resolvido_sem_retorno'),
    'Ficaram pendentes'             => array('aguardando_cliente', 'encaminhado'),
    'Falharam'                      => array('nao_resolvido', 'sem_resposta'),
    'Fora da conta (sem pedido para avaliar)' => array('so_cumprimento', 'nao_e_atendimento', 'sem_mensagem_cliente'),
    'Ainda sem detalhe'             => array('indefinido', 'pendente'),
);
$COR_GRUPO = array('Resolvidas' => 'var(--pri)', 'Ficaram pendentes' => '#d99a2b', 'Falharam' => 'var(--vermelho)',
                   'Fora da conta (sem pedido para avaliar)' => '#9aa5b6', 'Ainda sem detalhe' => '#d3dae5');
function rotDesfecho($k)
{
    if ($k === 'pendente') {
        return array('Ainda não relidas pela IA', 'Auditadas antes do detalhamento. A IA está relendo aos poucos; aqui aparecem os fatos que já temos.');
    }
    return isset($GLOBALS['DESFECHOS'][$k]) ? $GLOBALS['DESFECHOS'][$k] : array(ucfirst((string)$k), '');
}
$COR_RES = array('sim' => 'var(--pri)', 'parcial' => '#d99a2b', 'nao' => 'var(--vermelho)', 'incerto' => '#b4bdcb');
$T = $DEC['total'];
$conclusivas = $T['sim'] + $T['parcial'] + $T['nao'];
$taxa = $conclusivas ? 100.0 * $T['sim'] / $conclusivas : null;
$taxaComParcial = $conclusivas ? 100.0 * ($T['sim'] + $T['parcial']) / $conclusivas : null;
$temFiltro = count(array_filter($X, 'strlen')) > 0;

/** Barra 100% empilhada com os quatro vereditos; cada parte filtra a lista */
function barraRes($d, $extra = array(), $alta = false)
{
    global $ROT_RES, $COR_RES;
    $tot = max(1, $d['sim'] + $d['parcial'] + $d['nao'] + $d['incerto']);
    $h = '<div class="pilha' . ($alta ? ' alta' : '') . '">';
    foreach (array('sim', 'parcial', 'nao', 'incerto') as $k) {
        if (!$d[$k]) {
            continue;
        }
        $pc = 100.0 * $d[$k] / $tot;
        $h .= '<a href="' . h(url(array_merge($extra, array('res' => $k, 'pg' => null)))) . '#lista" style="width:' . round($pc, 2) . '%;background:' . $COR_RES[$k] . '" '
            . 'title="' . h($ROT_RES[$k]) . ': ' . num($d[$k]) . ' (' . pct($pc) . ')">' . ($pc >= 9 ? '<span>' . pct($pc, 0) . '</span>' : '') . '</a>';
    }
    return $h . '</div>';
}
function taxaRes($d)
{
    $c = $d['sim'] + $d['parcial'] + $d['nao'];
    return $c ? 100.0 * $d['sim'] / $c : null;
}
?>
<style>
.volta{display:inline-flex;gap:6px;align-items:center;color:var(--tinta-2);text-decoration:none;font-size:13px;margin:-8px 0 14px}
.volta:hover{color:var(--tinta)}
.intro{font-family:var(--serif);font-size:clamp(19px,1.7vw,23px);line-height:1.4;margin:0 0 18px;max-width:62ch}
.pilha{display:flex;height:14px;border-radius:7px;overflow:hidden;background:var(--linha-2);gap:2px}
.pilha.alta{height:34px;border-radius:9px}
.pilha a{display:flex;align-items:center;justify-content:center;min-width:3px;color:#fff;font-size:12px;font-weight:600;text-decoration:none;transition:filter .15s}
.pilha a:hover{filter:brightness(1.1)}
.leg-res{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:14px;margin-top:16px}
.leg-res a{display:block;text-decoration:none;color:inherit;padding:10px 12px;border-radius:10px;border:1px solid var(--linha);background:#fff}
.leg-res a:hover{border-color:#c6cfdc}
.leg-res a.on{border-color:var(--pri);box-shadow:0 0 0 3px var(--pri-claro)}
.leg-res .t{display:flex;align-items:center;gap:7px;font-weight:600;font-size:13px}
.leg-res .t i{width:10px;height:10px;border-radius:3px;flex:none}
.leg-res .v{font-size:22px;font-weight:600;letter-spacing:-.4px;margin:4px 0 2px;font-variant-numeric:tabular-nums}
.leg-res .v small{font-size:13px;color:var(--tinta-3);font-weight:500}
.leg-res p{margin:0;font-size:12.5px;color:var(--tinta-2);line-height:1.45}
.nota-conta{margin-top:14px;padding:11px 14px;border-radius:10px;background:var(--pri-claro);color:var(--pri-2);font-size:13.5px}
.linhas-pilha{display:flex;flex-direction:column;gap:14px}
.linha-pilha .cab{display:flex;justify-content:space-between;gap:10px;font-size:13px;margin-bottom:6px}
.linha-pilha .cab b{font-weight:600}
.linha-pilha .cab span{color:var(--tinta-3);font-variant-numeric:tabular-nums}
.precisao .grande{font-size:30px;font-weight:600;letter-spacing:-.6px}
.chips-f{display:flex;flex-wrap:wrap;gap:6px 14px;align-items:center;margin:4px 0 14px}
.chips-f .grupo{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.chips-f .rot{font-size:12px;color:var(--tinta-3);margin-right:2px}
.chip{padding:5px 11px;border-radius:999px;border:1px solid #d3dae5;background:#fff;color:var(--tinta-2);font-size:12.5px;font-weight:500;text-decoration:none;white-space:nowrap}
.chip:hover{border-color:#b4bfce;color:var(--tinta)}
.chip.on{background:var(--tinta);border-color:var(--tinta);color:#fff}
.conv{background:var(--cartao);border:1px solid var(--linha);border-radius:12px;padding:16px 18px;margin-bottom:12px;scroll-margin-top:80px}
.conv:target{border-color:var(--pri);box-shadow:0 0 0 3px var(--pri-claro)}
.conv-cab{display:flex;gap:12px;align-items:flex-start;flex-wrap:wrap}
.conv-cab h4{margin:0;font-size:15px;font-weight:600;flex:1;min-width:200px}
.res-badge{display:inline-flex;align-items:center;gap:6px;padding:3px 10px;border-radius:999px;font-size:12px;font-weight:600;white-space:nowrap}
.res-badge::before{content:"";width:7px;height:7px;border-radius:50%;background:currentColor}
.res-sim{background:var(--pri-claro);color:var(--pri-2)}.res-parcial{background:var(--ambar-claro);color:var(--ambar)}.res-nao{background:var(--vermelho-claro);color:var(--vermelho-2)}.res-incerto{background:var(--linha-2);color:var(--tinta-2)}
.conv .meta{display:flex;flex-wrap:wrap;gap:6px 12px;color:var(--tinta-3);font-size:12.5px;margin:6px 0 10px}
.conv .resumo{margin:0 0 8px;color:var(--tinta-2);line-height:1.55;max-width:90ch}
.conv .falha{font-size:13px;color:var(--tinta-2);margin:4px 0}
.conv .falha i{font-family:var(--serif)}
.conv-pe{display:flex;gap:10px;align-items:center;flex-wrap:wrap;margin-top:12px;padding-top:12px;border-top:1px solid var(--linha-2)}
.validar{display:flex;gap:6px;align-items:center;flex-wrap:wrap}
.validar span{font-size:12.5px;color:var(--tinta-2);margin-right:4px}
.validar button{padding:6px 11px;font-size:12.5px}
.validar button.on{background:var(--tinta);color:#fff;border-color:var(--tinta)}
.validado{font-size:12.5px;color:#0a6b3c}
.paginas{display:flex;gap:8px;align-items:center;justify-content:center;margin:18px 0}
.paginas span{color:var(--tinta-3);font-size:13px}
.nota-conta.link{display:block;text-decoration:none;background:var(--linha-2);color:var(--tinta-2)}
.nota-conta.link:hover{color:var(--tinta)}
.aviso-rele{margin:0 0 14px;padding:10px 14px;border-radius:10px;background:#f3f6f9;color:var(--tinta-2);font-size:13px;line-height:1.5}
.desf{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:18px 28px}
.desf-g{min-width:0}
.desf-gt{display:flex;align-items:center;gap:8px;font-weight:600;font-size:13.5px;margin-bottom:6px}
.desf-gt i{width:10px;height:10px;border-radius:3px;flex:none}
.desf-gt span{margin-left:auto;color:var(--tinta-3);font-weight:500;font-variant-numeric:tabular-nums}
.desf-l{display:grid;grid-template-columns:minmax(0,1fr) 90px 64px;gap:12px;align-items:center;padding:8px 8px;margin:0 -8px;border-radius:8px;text-decoration:none;color:inherit}
.desf-l:hover{background:#f6f8fb}
.desf-l.on{background:var(--pri-claro)}
.desf-t b{display:block;font-weight:500;font-size:13.5px}
.desf-t small{display:block;color:var(--tinta-3);font-size:12px;line-height:1.4;margin-top:1px}
.desf-b{height:8px;border-radius:4px;background:var(--linha-2);overflow:hidden}
.desf-b i{display:block;height:100%;border-radius:4px}
.desf-n{text-align:right;font-weight:600;font-variant-numeric:tabular-nums}
.desf-n small{display:block;font-weight:500;font-size:11.5px;color:var(--tinta-3)}
.fo-grade{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:18px 28px}
.fo-l{display:grid;grid-template-columns:minmax(0,1fr) 70px 44px 34px;gap:10px;align-items:center;padding:6px 8px;margin:0 -8px;border-radius:8px;text-decoration:none;color:inherit;font-size:13px}
.fo-l:hover{background:#f6f8fb}
.fo-l b{text-align:right;font-variant-numeric:tabular-nums}
.fo-l small{color:var(--tinta-3);font-size:11.5px;text-align:right}
.fo-b{height:7px;border-radius:4px;background:var(--linha-2);overflow:hidden}
.fo-b i{display:block;height:100%;background:#9aa5b6;border-radius:4px}
.desfecho-tag{color:var(--tinta-2)}
.sit-cab{display:flex;justify-content:space-between;gap:16px;align-items:flex-start;flex-wrap:wrap}
.sit-resumo{font-size:14.5px;line-height:1.6;color:var(--tinta);margin:4px 0 14px;max-width:110ch}
.sit-tab{border-top:1px solid var(--linha)}
.sit-l{display:grid;grid-template-columns:minmax(0,2.3fr) 76px minmax(0,1.6fr) 96px 112px 170px;gap:14px;align-items:center;padding:11px 8px;border-bottom:1px solid var(--linha-2)}
.sit-l.on{background:var(--pri-claro)}
.sit-h{font-size:12px;color:var(--tinta-3);padding-top:10px;padding-bottom:8px}
.sit-t b{display:block;font-weight:500;font-size:13.5px}
.sit-t small{display:block;color:var(--tinta-3);font-size:12px;line-height:1.4;margin-top:1px}
.sit-n,.sit-i,.sit-v{text-align:right;font-variant-numeric:tabular-nums}
.sit-n b,.sit-i b,.sit-v b{display:block;font-weight:600}
.sit-n small,.sit-i small,.sit-v small{display:block;color:var(--tinta-3);font-size:11.5px}
.sit-a{display:flex;gap:6px;justify-content:flex-end}
.sit-a .btn{padding:5px 10px;font-size:12.5px}
.sit-leg{display:flex;flex-wrap:wrap;gap:6px 16px;font-size:12px;color:var(--tinta-3);margin:10px 0 0}
.sit-leg i{display:inline-block;width:9px;height:9px;border-radius:2px;margin-right:5px;vertical-align:-1px}
.sit-rodape{display:grid;grid-template-columns:minmax(0,1.3fr) minmax(0,1fr);gap:16px;margin-top:16px}
.sit-conf,.sit-se{background:#f6f8fb;border-radius:10px;padding:12px 14px;font-size:13px;color:var(--tinta-2)}
.sit-conf b,.sit-se b{color:var(--tinta)}
.sit-conf p,.sit-se p{margin:4px 0 0;line-height:1.5}
.enc{max-width:760px}
.enc-l{grid-template-columns:minmax(0,1fr) 120px 52px 38px}
.enc-l.on{background:var(--pri-claro)}
.enc-med{color:var(--tinta-3);font-size:12px}
.fatos{display:flex;flex-wrap:wrap;gap:4px 14px;font-size:12.5px;color:var(--tinta-2);margin:0 0 8px;padding:7px 10px;background:#f6f8fb;border-radius:8px}
.fatos b{font-weight:600;color:var(--tinta)}
.amostra-aviso{padding:12px 14px;border-radius:10px;background:var(--pri-claro);color:var(--pri-2);font-size:13.5px;margin:0 0 14px;line-height:1.5}
.validar select{height:32px;font-size:12.5px;max-width:280px}
@media (max-width:1100px){
  .sit-h{display:none}
  .sit-l{grid-template-columns:minmax(0,1fr) auto;grid-template-areas:"t n" "c c" "i v" "a a";gap:8px 12px}
  .sit-t{grid-area:t}.sit-n{grid-area:n}.sit-c{grid-area:c}.sit-i{grid-area:i;text-align:left}.sit-v{grid-area:v}.sit-a{grid-area:a;justify-content:flex-start}
  .sit-i::before{content:"Fechadas por falta de interação";display:block;font-size:11.5px;color:var(--tinta-3)}
  .sit-v::before{content:"Conferidas por pessoas";display:block;font-size:11.5px;color:var(--tinta-3)}
  .sit-rodape{grid-template-columns:minmax(0,1fr)}
  .enc-l{grid-template-columns:minmax(0,1fr) 60px 44px 34px}
}
@media (max-width:900px){.desf,.fo-grade{grid-template-columns:minmax(0,1fr)}.desf-l{grid-template-columns:minmax(0,1fr) 60px 52px}}
@media (max-width:900px){.leg-res{grid-template-columns:repeat(2,minmax(0,1fr))}.conv-pe{flex-direction:column;align-items:flex-start}}
</style>

<a class="volta" href="<?= h(url(array('p' => 'qualidade'), array('res', 'risco', 'quem', 'nota', 'semresp', 'validado', 'motivo', 'falha', 'pg'))) ?>">
  <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M15 6l-6 6 6 6"/></svg>Voltar para Qualidade</a>

<?php if (!$T['total']): ?>
  <div class="painel"><div class="vazio">Nenhuma conversa auditada com esses filtros. Escolha um período maior ou limpe os filtros.</div></div>
<?php else: ?>

<p class="intro">
  <?php if ($temFiltro): ?>Nesta seleção, <?php endif; ?>
  A IA leu <?= num($T['total']) ?> conversas e conseguiu concluir <?= num($conclusivas) ?>.
  <?= num($T['sim']) ?> tiveram evidência clara de solução (<?= pct($taxa) ?>)<?php if ($T['parcial']): ?>, e outras <?= num($T['parcial']) ?> foram respondidas, mas sem confirmação de que o problema acabou<?php endif; ?>.
</p>

<div class="grade">
  <div class="painel c12" data-tour="1" data-tour-titulo="De onde vem o número" data-tour-texto="Cada conversa recebe um de quatro vereditos. Só as resolvidas contam a favor; as incertas ficam fora da conta. Clique em qualquer parte para ver as conversas.">
    <h3 class="cab-painel">Como chegamos aos <?= pct($taxa) ?> <?= explica('resolucao_real') ?></h3>
    <p class="leg">Resolvidas de fato ÷ conversas que a IA conseguiu concluir (resolvidas + em parte + não resolvidas)</p>
    <?= barraRes($T, array(), true) ?>
    <div class="leg-res">
      <?php
      $desc = array(
        'sim'     => 'Há evidência de solução: o cliente confirmou ou a resposta resolve claramente o pedido.',
        'parcial' => 'O suporte respondeu, mas o cliente não confirmou ou ficou faltando parte do pedido. Conta como não resolvida.',
        'nao'     => 'O problema ficou sem solução: encerrada sem retorno, cliente sem resposta ou pedido não atendido.',
        'incerto' => 'Não havia pedido de suporte para avaliar: só cumprimento, sem mensagem do cliente, notificação ou propaganda. Não entra na conta.',
      );
      foreach (array('sim', 'parcial', 'nao', 'incerto') as $k): $pc = $T['total'] ? 100.0 * $T[$k] / $T['total'] : 0; ?>
        <a href="<?= h(url(array('res' => $X['res'] === $k ? null : $k, 'pg' => null))) ?>#lista" class="<?= $X['res'] === $k ? 'on' : '' ?>">
          <div class="t"><i style="background:<?= $COR_RES[$k] ?>"></i><?= $ROT_RES[$k] ?></div>
          <div class="v"><?= num($T[$k]) ?> <small><?= pct($pc, 0) ?></small></div>
          <p><?= h($desc[$k]) ?></p>
        </a>
      <?php endforeach; ?>
    </div>
    <?php if ($T['parcial'] && $taxaComParcial !== null): ?>
      <div class="nota-conta">Se as conversas respondidas sem confirmação ("em parte") contassem como resolvidas, a taxa seria <b><?= pct($taxaComParcial) ?></b>. A diferença mostra quanto do número depende de o cliente confirmar a solução.</div>
    <?php endif; ?>
    <?php if ($T['incerto']): ?>
      <a class="nota-conta link" href="#fora"><?= num($T['incerto']) ?> conversas ficaram fora da conta. Veja abaixo o que são.</a>
    <?php endif; ?>
  </div>

  <?php
  // ---------------- situações: o que aconteceu, como conta e quanto já foi conferido por pessoas
  $SITS = $GLOBALS['SITUACOES']; $totS = 0; $confT = 0; $acertoT = 0;
  foreach ($SIT as $r) { $totS += (int)$r['total']; $confT += (int)$r['conferidas']; $acertoT += (int)$r['acerto']; }
  $sv = function ($k, $c = 'total') use ($SIT) { return isset($SIT[$k]) ? (int)$SIT[$k][$c] : 0; };
  $nInat = minInatividade();
  // "e se a régua fosse outra?"
  $conc = $T['sim'] + $T['parcial'] + $T['nao'];
  $visNao = $sv('solucao_visualizada', 'parcial') + $sv('solucao_visualizada', 'nao');
  $simVis = $conc ? 100.0 * ($T['sim'] + $visNao) / $conc : null;
  $expConc = $sv('explicou_e_sumiu', 'sim') + $sv('explicou_e_sumiu', 'parcial') + $sv('explicou_e_sumiu', 'nao');
  $simExp = ($conc - $expConc) > 0 ? 100.0 * ($T['sim'] - $sv('explicou_e_sumiu', 'sim')) / ($conc - $expConc) : null;
  ?>
  <div class="painel c12" id="desfechos" data-tour="2" data-tour-titulo="O que aconteceu em cada conversa" data-tour-texto="Cada linha é uma situação, na linguagem do suporte. A barra mostra como essas conversas contam no indicador. Clique em Ver para abrir as conversas, ou em Conferir para revisar 10 ao acaso e medir se a IA acerta.">
    <div class="sit-cab">
      <div><h3 class="cab-painel">O que aconteceu nas conversas <?= explica('desfecho') ?></h3>
        <p class="leg">A leitura da IA cruzada com fatos das mensagens: quem falou por último, se o cliente visualizou, quem encerrou e depois de quanto tempo.</p></div>
      <a class="btn" href="<?= h(url(array('csv' => '1', 'pg' => null))) ?>">Baixar planilha com os links</a>
    </div>
    <p class="sit-resumo">
      Das <?= num($totS) ?> conversas: <b><?= num($sv('resolvido_confirmado')) ?></b> tiveram a solução confirmada pelo cliente;
      <b><?= num($sv('solucao_visualizada') + $sv('solucao_sem_retorno')) ?></b> receberam a solução e não responderam<?php if ($sv('solucao_visualizada')): ?> (<?= num($sv('solucao_visualizada')) ?> visualizaram)<?php endif; ?>;
      <b><?= num($sv('explicou_e_sumiu')) ?></b> explicaram o problema e sumiram antes da solução;
      <b><?= num($sv('so_cumprimento')) ?></b> só mandaram um cumprimento;
      <b><?= num($sv('sem_resposta')) ?></b> ficaram sem resposta<?php if ($sv('em_analise')): ?>; <?= num($sv('em_analise')) ?> ainda estão em análise<?php endif; ?>.
    </p>
    <?php if ((int)$RELE['pendentes'] || (int)$RELE['sem_fatos']): ?>
      <div class="aviso-rele">Em andamento: a IA está relendo <?= num($RELE['pendentes']) ?> conversas auditadas antes deste detalhamento<?= (int)$RELE['sem_fatos'] ? ' e o sistema está levantando os fatos de ' . num($RELE['sem_fatos']) . ' (quem encerrou, se o cliente visualizou)' : '' ?>. Os números desta tela vão se completando ao longo do dia.
        <?php if (!confLigado('qa_reclassificar')): ?> <b>A releitura pela IA está desligada em Configurações.</b><?php endif; ?></div>
    <?php endif; ?>

    <div class="sit-tab" role="table">
      <div class="sit-l sit-h" role="row">
        <span>Situação</span><span>Conversas</span><span>Como conta no indicador</span><span title="Encerradas <?= $nInat ?> minutos ou mais depois da última mensagem">Fechadas por falta de interação</span><span>Conferidas por pessoas</span><span></span>
      </div>
      <?php foreach ($SITS as $k => $info): if (empty($SIT[$k]['total'])) continue; $r = $SIT[$k]; $on = $X['sit'] === $k; ?>
        <div class="sit-l <?= $on ? 'on' : '' ?>" role="row">
          <div class="sit-t"><b><?= h($info[0]) ?></b><small><?= h($info[1]) ?></small></div>
          <div class="sit-n"><b><?= num($r['total']) ?></b><small><?= pct($totS ? 100.0 * $r['total'] / $totS : 0, 0) ?></small></div>
          <div class="sit-c"><?= barraRes(array('sim' => (int)$r['sim'], 'parcial' => (int)$r['parcial'], 'nao' => (int)$r['nao'], 'incerto' => (int)$r['incerto']), array('sit' => $k)) ?></div>
          <div class="sit-i"><?php if ((int)$r['com_fatos']): ?><b><?= num($r['inativ']) ?></b><small><?= pct(100.0 * $r['inativ'] / max(1, (int)$r['com_fatos']), 0) ?></small><?php else: ?><small>levantando</small><?php endif; ?></div>
          <div class="sit-v"><?php if ((int)$r['conferidas']): ?><b><?= num($r['conferidas']) ?></b><small>IA certa em <?= pct(100.0 * $r['acerto'] / $r['conferidas'], 0) ?></small><?php else: ?><small>nenhuma ainda</small><?php endif; ?></div>
          <div class="sit-a">
            <a class="btn" href="<?= h(url(array('sit' => $k, 'amostra' => null, 'pg' => null))) ?>#lista">Ver</a>
            <?php if ($k !== 'em_analise'): ?><a class="btn" href="<?= h(url(array('sit' => $k, 'amostra' => '1', 'pg' => null))) ?>#lista" title="10 conversas ao acaso, ainda não conferidas">Conferir 10</a><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
    <div class="sit-leg">
      <span><i style="background:var(--pri)"></i>Conta como resolvida</span><span><i style="background:#d99a2b"></i>Em parte (conta como não resolvida)</span>
      <span><i style="background:var(--vermelho)"></i>Não resolvida</span><span><i style="background:#b4bdcb"></i>Fora da conta</span>
    </div>

    <div class="sit-rodape">
      <div class="sit-conf">
        <b>Conferência humana</b>
        <?php if ($confT): ?>
          <p><?= num($confT) ?> conversas conferidas por pessoas. A IA acertou a situação e o resultado em <b><?= pct(100.0 * $acertoT / $confT, 0) ?></b> delas.<?= $confT < 30 ? ' Com menos de 30 conferidas, ainda é cedo para confiar nesse percentual.' : '' ?></p>
        <?php else: ?>
          <p>Nenhuma conversa conferida ainda. Para dar segurança ao número, confira 10 ao acaso nas situações maiores (botão "Conferir 10"): abra no iTalk, leia e marque o que aconteceu de fato. A tela mostra quanto a IA acerta em cada situação.</p>
        <?php endif; ?>
      </div>
      <?php if ($conc && ($simVis !== null || $simExp !== null)): ?>
      <div class="sit-se">
        <b>E se a régua fosse outra?</b>
        <p>Hoje: <b><?= pct($taxa) ?></b> resolvidas de fato.</p>
        <?php if ($visNao): ?><p>Se "recebeu a solução e visualizou" contasse como resolvida: <b><?= pct($simVis) ?></b>.</p><?php endif; ?>
        <?php if ($expConc): ?><p>Se "explicou o problema e sumiu" ficasse fora da conta: <b><?= pct($simExp) ?></b>.</p><?php endif; ?>
        <?php if ($taxaComParcial !== null): ?><p>Se toda resposta sem confirmação contasse como resolvida: <b><?= pct($taxaComParcial) ?></b>.</p><?php endif; ?>
      </div>
      <?php endif; ?>
    </div>
  </div>

  <?php
  // ---------------- como as conversas foram encerradas (fatos)
  $encT = 0; foreach ($ENC as $e) { $encT += (int)$e['n']; }
  if ($encT): $maxE = 1; foreach ($ENC as $e) { $maxE = max($maxE, (int)$e['n']); } ?>
  <div class="painel c12" id="encerramento">
    <h3 class="cab-painel">Como as conversas foram encerradas <?= explica('encerramento') ?></h3>
    <p class="leg">Quem encerrou e quanto tempo depois da última mensagem. "Falta de interação" é encerrar <?= $nInat ?> minutos ou mais depois da última mensagem (ajustável em Configurações).</p>
    <div class="enc">
      <?php foreach ($GLOBALS['ENCERRAMENTOS'] as $k => $rot): if (empty($ENC[$k]['n'])) continue; $e = $ENC[$k]; $on = $X['fech'] === $k; ?>
        <a class="fo-l enc-l <?= $on ? 'on' : '' ?>" href="<?= h(url(array('fech' => $on ? null : $k, 'pg' => null))) ?>#lista">
          <span><?= h($rot) ?><?php if ($e['med'] !== null && in_array($k, array('atend_rapido', 'atend_inativ', 'automacao', 'bot'), true)): ?><small class="enc-med"> · em geral <?= duracao($e['med']) ?> depois</small><?php endif; ?></span>
          <div class="fo-b"><i style="width:<?= round(100 * $e['n'] / $maxE, 1) ?>%;background:<?= $k === 'atend_inativ' ? '#d99a2b' : '#9aa5b6' ?>"></i></div>
          <b><?= num($e['n']) ?></b><small><?= pct(100.0 * $e['n'] / $encT, 0) ?></small>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endif; ?>

  <?php
  // ---------------- por que ficaram fora da conta (fatos objetivos, sem IA)
  $FO = $DEC['fora']; $fT = (int)$FO['total'];
  if ($fT):
    $lnk = function ($extra) { return h(url(array_merge(array('res' => 'incerto', 'desfecho' => null, 'msgs' => null, 'resp' => null, 'pg' => null), $extra))) . '#lista'; };
    $lin = function ($rot, $n, $extra, $base = null) use ($fT, $lnk) {
        $b = max(1, $base === null ? $fT : (int)$base);
        return '<a class="fo-l" href="' . $lnk($extra) . '"><span>' . h($rot) . '</span><div class="fo-b"><i style="width:' . round(100 * $n / $b, 1) . '%"></i></div><b>' . num($n) . '</b><small>' . pct(100.0 * $n / $b, 0) . '</small></a>';
    };
    $desfFora = array();
    foreach ($DS as $k => $d) { if (!empty($d['incerto'])) { $desfFora[$k] = (int)$d['incerto']; } }
    arsort($desfFora);
  ?>
  <div class="painel c12" id="fora">
    <h3 class="cab-painel">Por que <?= num($fT) ?> conversas ficaram fora da conta <?= explica('fora_conta') ?></h3>
    <p class="leg">São conversas em que não havia um pedido de suporte para avaliar. Os números abaixo vêm direto das mensagens, sem depender da IA.</p>
    <div class="fo-grade">
      <div>
        <div class="sub-h">Quantas mensagens o cliente mandou</div>
        <?= $lin('Nenhuma', (int)$FO['m0'], array('msgs' => '0')) ?>
        <?= $lin('Só 1 mensagem', (int)$FO['m1'], array('msgs' => '1')) ?>
        <?= $lin('2 ou 3 mensagens', (int)$FO['m2a3'], array('msgs' => '2a3')) ?>
        <?= $lin('4 ou mais', (int)$FO['m4mais'], array('msgs' => '4mais')) ?>
      </div>
      <div>
        <div class="sub-h">Quem respondeu<?= (int)$FO['com_msg'] < $fT ? ' (nas ' . num($FO['com_msg']) . ' em que o cliente escreveu)' : '' ?></div>
        <?= $lin('Ninguém respondeu', (int)$FO['r_ninguem'], array('resp' => 'ninguem'), $FO['com_msg']) ?>
        <?= $lin('Só a Guta', (int)$FO['r_guta'], array('resp' => 'guta'), $FO['com_msg']) ?>
        <?= $lin('Um atendente', (int)$FO['r_humano'], array('resp' => 'humano'), $FO['com_msg']) ?>
        <p class="leg" style="margin:10px 0 0"><?= num($FO['curtas']) ?> duraram menos de 5 minutos e <?= num($FO['sem_resposta']) ?> terminaram com a última mensagem do cliente sem resposta.</p>
      </div>
      <div>
        <div class="sub-h">O que a IA identificou</div>
        <?php $semDet = 0; foreach ($desfFora as $k => $n): if ($k === 'pendente' || $k === 'indefinido') { $semDet += $n; continue; } list($rot) = rotDesfecho($k); ?>
          <?= $lin($rot, $n, array('desfecho' => $k)) ?>
        <?php endforeach; ?>
        <?php if ($semDet): ?><?= $lin('Ainda sendo relidas', $semDet, array('desfecho' => 'pendente')) ?><?php endif; ?>
        <?php if (!$desfFora): ?><p class="leg">Nada identificado ainda.</p><?php endif; ?>
      </div>
    </div>
  </div>
  <?php endif; ?>

  <div class="painel c6" data-tour="3" data-tour-titulo="Cliente x IA" data-tour-texto="Compara a nota que o cliente deu com o veredito da IA. Se muitas conversas com nota 4 ou 5 aparecem como não resolvidas, a régua da IA está rígida demais e vale validar algumas.">
    <h3 class="cab-painel">O que o cliente disse e o que a IA concluiu <?= explica('cliente_ia') ?></h3>
    <p class="leg">Veredito da IA conforme a nota do cliente</p>
    <div class="linhas-pilha">
      <?php foreach (array('boa' => array('Cliente deu nota 4 ou 5', 'com'), 'baixa' => array('Cliente deu nota 1 a 3', 'com'), 'sem' => array('Cliente não avaliou', 'sem')) as $g => $info):
        if (empty($DEC['nota'][$g])) continue; $d = $DEC['nota'][$g]; ?>
        <div class="linha-pilha">
          <div class="cab"><b><?= $info[0] ?></b><span><?= num($d['total']) ?> conversas, <?= pct(taxaRes($d)) ?> resolvidas</span></div>
          <?= barraRes($d, array('nota' => $info[1])) ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="painel c6">
    <h3 class="cab-painel">Quem atendeu <?= explica('guta_vs_humano') ?></h3>
    <p class="leg">Veredito conforme a conversa teve ou não atendente humano</p>
    <div class="linhas-pilha">
      <?php foreach (array('guta' => 'Só a Guta', 'humano' => 'Com atendente') as $g => $rot): if (empty($DEC['quem'][$g])) continue; $d = $DEC['quem'][$g]; ?>
        <div class="linha-pilha">
          <div class="cab"><b><?= $rot ?></b><span><?= num($d['total']) ?> conversas, <?= pct(taxaRes($d)) ?> resolvidas</span></div>
          <?= barraRes($d, array('quem' => $g)) ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="painel c7">
    <h3 class="cab-painel">Por assunto <?= explica('motivo_contato') ?></h3>
    <p class="leg">Onde a resolução é mais baixa</p>
    <div class="linhas-pilha">
      <?php $i = 0; foreach ($DEC['assuntos'] as $m => $d): if (++$i > 8) break; ?>
        <div class="linha-pilha">
          <div class="cab"><b><?= h(isset($GLOBALS['MOTIVOS_CONTATO'][$m]) ? $GLOBALS['MOTIVOS_CONTATO'][$m] : ucfirst((string)$m)) ?></b><span><?= num($d['total']) ?> conversas, <?= pct(taxaRes($d)) ?> resolvidas</span></div>
          <?= barraRes($d, array('motivo' => $m)) ?>
        </div>
      <?php endforeach; ?>
    </div>
  </div>

  <div class="painel c5">
    <h3 class="cab-painel">Por que não foram resolvidas <?= explica('falhas') ?></h3>
    <p class="leg">Principal falha nas conversas não resolvidas ou resolvidas em parte</p>
    <?php if ($DEC['falhas']): $mx = (int)$DEC['falhas'][0]['n']; ?>
      <div class="hbar">
        <?php foreach ($DEC['falhas'] as $f): ?>
          <div class="t"><a href="<?= h(url(array('falha' => $f['k'], 'pg' => null))) ?>#lista" style="color:inherit;text-decoration:none"><?= h(rotulo('CATEGORIAS', $f['k'])) ?></a></div>
          <div class="b"><i style="width:<?= round(100 * $f['n'] / $mx, 1) ?>%;background:var(--vermelho)"></i></div><div class="n"><?= num($f['n']) ?></div>
        <?php endforeach; ?>
      </div>
    <?php else: ?><div class="vazio">Sem falhas registradas.</div><?php endif; ?>

    <div class="precisao" style="margin-top:22px;padding-top:18px;border-top:1px solid var(--linha-2)" data-tour="4" data-tour-titulo="Precisão da IA" data-tour-texto="Quando alguém valida uma conversa, a avaliação humana passa a valer no indicador. Aqui aparece quanto a IA acerta.">
      <h3 class="cab-painel">Precisão da IA <?= explica('precisao_ia') ?></h3>
      <?php if ((int)$PREC['n']): ?>
        <div class="grande"><?= pct(100 * $PREC['concorda'] / $PREC['n'], 0) ?></div>
        <p class="leg" style="margin:2px 0 8px">de acerto em <?= num($PREC['n']) ?> conversas validadas por pessoas.
          <?php if ((int)$PREC['ia_dura']): ?> Em <?= num($PREC['ia_dura']) ?> a IA foi mais rígida que a pessoa.<?php endif; ?>
          <?php if ((int)$PREC['ia_branda']): ?> Em <?= num($PREC['ia_branda']) ?> foi mais branda.<?php endif; ?></p>
        <a class="chip" href="<?= h(url(array('validado' => 'discorda', 'pg' => null))) ?>#lista">Ver discordâncias</a>
      <?php else: ?>
        <p class="leg" style="margin:4px 0 10px">Ninguém validou conversas ainda. Valide de 20 a 30 (de preferência as não resolvidas) para medir se a IA está acertando.</p>
      <?php endif; ?>
      <a class="chip" href="<?= h(url(array('validado' => 'nao', 'res' => 'nao', 'pg' => null))) ?>#lista">Validar conversas não resolvidas</a>
    </div>
  </div>
</div>

<h2 class="titulo-secao" id="lista" style="margin-top:30px"><span style="font-family:var(--serif);font-weight:500;font-size:21px">Conversas</span>
  <span style="font-size:13px;color:var(--tinta-3);font-family:var(--sans)"><?= num($TOTAL_CONV) ?> com esses filtros</span></h2>
<div class="chips-f">
  <div class="grupo"><span class="rot">Resultado</span>
    <a class="chip <?= $X['res'] === '' ? 'on' : '' ?>" href="<?= h(url(array('res' => null, 'pg' => null))) ?>#lista">Todos</a>
    <?php foreach ($ROT_RES as $k => $v): ?><a class="chip <?= $X['res'] === $k ? 'on' : '' ?>" href="<?= h(url(array('res' => $k, 'pg' => null))) ?>#lista"><?= $v ?></a><?php endforeach; ?>
  </div>
  <div class="grupo"><span class="rot">Atendimento</span>
    <a class="chip <?= $X['quem'] === '' ? 'on' : '' ?>" href="<?= h(url(array('quem' => null, 'pg' => null))) ?>#lista">Todos</a>
    <a class="chip <?= $X['quem'] === 'guta' ? 'on' : '' ?>" href="<?= h(url(array('quem' => 'guta', 'pg' => null))) ?>#lista">Só a Guta</a>
    <a class="chip <?= $X['quem'] === 'humano' ? 'on' : '' ?>" href="<?= h(url(array('quem' => 'humano', 'pg' => null))) ?>#lista">Com atendente</a>
  </div>
  <div class="grupo"><span class="rot">Nota</span>
    <a class="chip <?= $X['nota'] === '' ? 'on' : '' ?>" href="<?= h(url(array('nota' => null, 'pg' => null))) ?>#lista">Todas</a>
    <a class="chip <?= $X['nota'] === 'com' ? 'on' : '' ?>" href="<?= h(url(array('nota' => 'com', 'pg' => null))) ?>#lista">Com nota</a>
    <a class="chip <?= $X['nota'] === 'sem' ? 'on' : '' ?>" href="<?= h(url(array('nota' => 'sem', 'pg' => null))) ?>#lista">Sem nota</a>
  </div>
  <div class="grupo"><span class="rot">Mais</span>
    <a class="chip <?= $X['semresp'] ? 'on' : '' ?>" href="<?= h(url(array('semresp' => $X['semresp'] ? null : '1', 'pg' => null))) ?>#lista">Cliente sem resposta</a>
    <a class="chip <?= $X['risco'] === 'alto' ? 'on' : '' ?>" href="<?= h(url(array('risco' => $X['risco'] === 'alto' ? null : 'alto', 'pg' => null))) ?>#lista">Risco alto</a>
    <a class="chip <?= $X['validado'] === 'nao' ? 'on' : '' ?>" href="<?= h(url(array('validado' => $X['validado'] === 'nao' ? null : 'nao', 'pg' => null))) ?>#lista">Ainda não validadas</a>
    <?php if ($temFiltro): ?><a class="chip" href="<?= h(url(array(), $CHAVES_X)) ?>#lista">Limpar filtros</a><?php endif; ?>
  </div>
  <?php
  $ativos = array();
  if ($X['desfecho'] !== '') { list($r0) = rotDesfecho($X['desfecho']); $ativos['desfecho'] = $r0; }
  if ($X['sit'] !== '') { $ativos['sit'] = $GLOBALS['SITUACOES'][$X['sit']][0]; }
  if ($X['fech'] !== '') { $ativos['fech'] = $GLOBALS['ENCERRAMENTOS'][$X['fech']]; }
  if ($X['amostra'] !== '') { $ativos['amostra'] = 'Amostra de 10 ao acaso'; }
  if ($X['msgs'] !== '') { $mm = array('0' => 'Cliente não mandou mensagem', '1' => 'Cliente mandou 1 mensagem', '2a3' => 'Cliente mandou 2 ou 3 mensagens', '4mais' => 'Cliente mandou 4 ou mais'); $ativos['msgs'] = $mm[$X['msgs']]; }
  if ($X['resp'] !== '') { $rr = array('ninguem' => 'Ninguém respondeu', 'guta' => 'Só a Guta respondeu', 'humano' => 'Atendente respondeu'); $ativos['resp'] = $rr[$X['resp']]; }
  if ($X['motivo'] !== '') { $ativos['motivo'] = rotulo('MOTIVOS_CONTATO', $X['motivo']); }
  if ($X['falha'] !== '') { $ativos['falha'] = rotulo('CATEGORIAS', $X['falha']); }
  if ($ativos): ?>
  <div class="grupo"><span class="rot">Filtrando por</span>
    <?php foreach ($ativos as $k => $rot): ?><a class="chip on" href="<?= h(url(array($k => null, 'pg' => null))) ?>#lista" title="Tirar este filtro"><?= h($rot) ?> ✕</a><?php endforeach; ?>
  </div>
  <?php endif; ?>
</div>

<?php if ($X['amostra'] === '1'): ?>
  <div class="amostra-aviso"><b>Conferência por amostra.</b> Estas são até 10 conversas escolhidas ao acaso<?= $X['sit'] !== '' ? ' em "' . h($GLOBALS['SITUACOES'][$X['sit']][0]) . '"' : '' ?>, que ninguém conferiu ainda.
    Para cada uma: abra no iTalk, leia a conversa, escolha o que aconteceu e marque o resultado. A conferida sai da lista e o quadro de cima passa a mostrar quanto a IA acerta.
    <?php if (!$CONVS): ?><br><b>Todas as conversas desta situação já foram conferidas.</b><?php endif; ?></div>
<?php endif; ?>
<?php $voltaQs = '?' . http_build_query($_GET); ?>
<?php foreach ($CONVS as $c):
  $falhas = json_decode((string)$c['falhas'], true);
  $guta = ($c['teve_humano'] === false || $c['teve_humano'] === 'f');
  $semResp = ($c['cliente_sem_resposta'] === true || $c['cliente_sem_resposta'] === 't'); ?>
  <article class="conv" id="conv-<?= (int)$c['conversation_id'] ?>">
    <div class="conv-cab">
      <h4><?= h($c['assunto'] ? $c['assunto'] : 'Conversa ' . $c['conversation_id']) ?></h4>
      <span class="res-badge res-<?= h($c['resolvido']) ?>"><?= h($ROT_RES[$c['resolvido']]) ?><?= $c['humano_resolvido'] ? ' (validado)' : '' ?></span>
    </div>
    <div class="meta">
      <span>#<?= (int)$c['conversation_id'] ?></span>
      <span><?= date('d/m/Y H:i', strtotime($c['criada_em'])) ?></span>
      <span><?= $guta ? 'Só a Guta' : h($c['atendente'] ? $c['atendente'] : 'Atendente') ?></span>
      <span><?= h(isset($GLOBALS['MOTIVOS_CONTATO'][$c['motivo_contato']]) ? $GLOBALS['MOTIVOS_CONTATO'][$c['motivo_contato']] : '') ?></span>
      <span>Qualidade <?= $c['nota_qa'] === null ? '—' : (int)$c['nota_qa'] ?></span>
      <span><?= $c['nota_csat'] === null ? 'Sem nota do cliente' : 'Nota do cliente: ' . (int)$c['nota_csat'] ?></span>
      <?php if ($c['desfecho'] && $c['desfecho'] !== 'indefinido'): list($rd) = rotDesfecho($c['desfecho']); ?><span class="desfecho-tag"><?= h($rd) ?></span><?php endif; ?>
      <?php if ($semResp): ?><span style="color:var(--vermelho-2)">Cliente ficou sem resposta</span><?php endif; ?>
      <span><?= (int)$c['msgs_cliente'] ?> msg do cliente</span>
      <?php if ($c['maior_espera_min'] !== null && (float)$c['maior_espera_min'] >= 30): ?><span>Maior espera <?= duracao($c['maior_espera_min']) ?></span><?php endif; ?>
    </div>
    <?php if ($c['resumo']): ?><p class="resumo"><?= h($c['resumo']) ?></p><?php endif; ?>
    <?php if ($c['fatos_em']): $fat = array();
      $sitC = isset($GLOBALS['SITUACOES'][$c['situacao']]) ? $GLOBALS['SITUACOES'][$c['situacao']][0] : '';
      if ($c['ultimo_quem'] === 'cliente') { $fat[] = 'Última mensagem: <b>do cliente</b>'; }
      elseif ($c['ultimo_quem'] === 'suporte') {
        $fat[] = 'Última mensagem: <b>do suporte</b>';
        $fat[] = $c['ultima_resp_status'] === 'read' ? '<b>Cliente visualizou</b>' : ($c['ultima_resp_status'] === 'delivered' ? 'Entregue, <b>não visualizada</b>' : 'O canal não informa se foi lida');
      }
      if ($c['encerrado_nome']) {
        $inat = $c['silencio_min'] !== null && (float)$c['silencio_min'] >= minInatividade();
        $fat[] = 'Encerrada por <b>' . h($c['encerrado_nome']) . '</b>' . ($c['silencio_min'] !== null ? ' ' . h(duracao($c['silencio_min'])) . ' depois' . ($inat ? ' (falta de interação)' : '') : '');
      }
      if ($c['so_cumprimento'] === true || $c['so_cumprimento'] === 't') { $fat[] = 'O cliente <b>só mandou cumprimento</b>'; } ?>
      <div class="fatos"><?php if ($sitC): ?><span>Situação: <b><?= h($sitC) ?></b></span><?php endif; ?><?php foreach ($fat as $fx): ?><span><?= $fx ?></span><?php endforeach; ?></div>
    <?php elseif (isset($GLOBALS['SITUACOES'][$c['situacao']]) && $c['situacao'] !== 'em_analise'): ?>
      <div class="fatos"><span>Situação: <b><?= h($GLOBALS['SITUACOES'][$c['situacao']][0]) ?></b></span><span>Fatos das mensagens ainda sendo levantados</span></div>
    <?php endif; ?>
    <?php if (is_array($falhas)): foreach (array_slice($falhas, 0, 2) as $f): ?>
      <div class="falha"><b><?= h(isset($GLOBALS['QA_CRITERIOS'][$f['criterio']]) ? $GLOBALS['QA_CRITERIOS'][$f['criterio']] : ucfirst((string)$f['criterio'])) ?>:</b> <?= h($f['descricao']) ?><?= !empty($f['trecho']) ? ' <i>“' . h($f['trecho']) . '”</i>' : '' ?></div>
    <?php endforeach; endif; ?>
    <div class="conv-pe">
      <a class="btn" href="<?= h(rtrim(conf('italk_url'), '/') . '/app/accounts/3/conversations/' . (int)$c['conversation_id']) ?>" target="_blank" rel="noopener">Abrir no iTalk</a>
      <form class="validar" method="post">
        <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="validar"><input type="hidden" name="id" value="<?= (int)$c['conversation_id'] ?>">
        <input type="hidden" name="volta" value="<?= h($voltaQs) ?>">
        <span><?= $c['humano_resolvido'] ? 'Conferida por ' . h(ucfirst($c['validado_por'])) . '. Corrigir:' : 'Conferir:' ?></span>
        <select class="campo" name="desfecho" aria-label="O que aconteceu de fato">
          <?php $atual = $c['desfecho'] ? $c['desfecho'] : ''; ?>
          <option value=""<?= $atual === '' || $atual === 'indefinido' ? ' selected' : '' ?>>O que aconteceu?</option>
          <?php foreach ($GLOBALS['DESFECHOS'] as $dk => $dv): if ($dk === 'indefinido') continue; ?>
            <option value="<?= h($dk) ?>"<?= $atual === $dk ? ' selected' : '' ?>><?= h($dv[0]) ?><?= $c['desfecho_ia'] === $dk && !$c['humano_desfecho'] ? ' (IA)' : '' ?></option>
          <?php endforeach; ?>
        </select>
        <?php foreach (array('sim' => 'Resolvida', 'parcial' => 'Em parte', 'nao' => 'Não resolvida', 'incerto' => 'Fora da conta') as $k => $v): ?>
          <button class="btn <?= ($c['humano_resolvido'] ? $c['humano_resolvido'] === $k : false) ? 'on' : '' ?>" name="humano" value="<?= $k ?>" title="Resultado: <?= $v ?><?= $c['resolvido_ia'] === $k ? ' (é o que a IA disse)' : '' ?>"><?= $v ?><?= !$c['humano_resolvido'] && $c['resolvido_ia'] === $k ? ' ·IA' : '' ?></button>
        <?php endforeach; ?>
      </form>
      <?php if ($c['humano_resolvido']): ?>
        <form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="desfazer_validacao"><input type="hidden" name="id" value="<?= (int)$c['conversation_id'] ?>">
          <button class="btn" style="padding:6px 11px;font-size:12.5px">Desfazer</button></form>
      <?php endif; ?>
    </div>
  </article>
<?php endforeach; ?>

<?php $paginas = (int)ceil($TOTAL_CONV / 30); if ($paginas > 1): ?>
  <nav class="paginas" aria-label="Páginas">
    <?php if ($PG > 1): ?><a class="btn" href="<?= h(url(array('pg' => $PG - 1))) ?>#lista">Anteriores</a><?php endif; ?>
    <span>Página <?= $PG ?> de <?= $paginas ?></span>
    <?php if ($PG < $paginas): ?><a class="btn" href="<?= h(url(array('pg' => $PG + 1))) ?>#lista">Próximas</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php endif; ?>
