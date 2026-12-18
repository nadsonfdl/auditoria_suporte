<?php
// Aba Configurações (somente administradores). Cada seção é um formulário próprio.
function cfInicio($secao, $titulo, $desc)
{
    $GLOBALS['CF_SECAO'] = $secao;
    echo '<section class="cf-secao painel" id="' . h($secao) . '"><form method="post" autocomplete="off" id="form_' . h($secao) . '">'
       . '<input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="acao" value="salvar_config">'
       . '<input type="hidden" name="_secao" value="' . h($secao) . '">'
       . '<div class="cf-cab"><div><h2>' . h($titulo) . '</h2><p>' . $desc . '</p></div>';
}
function cfCabFim($ligar = null)
{
    if ($ligar) {
        echo cfChave($ligar, 'Ligado', true);
    }
    echo '</div><div class="cf-corpo">';
}
function cfFim($extra = '')
{
    // o rodapé fica fora do <form> para os formulários de teste não ficarem aninhados
    echo '</div></form><div class="cf-rodape"><button class="btn pri" type="submit" form="form_' . h($GLOBALS['CF_SECAO']) . '">Salvar</button>' . $extra . '</div></section>';
}
function cfChave($k, $rotulo, $grande = false)
{
    return '<label class="chave' . ($grande ? ' grande' : '') . '"><input type="hidden" name="_b[' . h($k) . ']" value="1">'
         . '<input type="checkbox" name="' . h($k) . '" value="1" ' . (confLigado($k) ? 'checked' : '') . '><span class="trilho"></span>'
         . ($grande ? '<span class="t-on">Ligado</span><span class="t-off">Desligado</span>' : '<span>' . h($rotulo) . '</span>') . '</label>';
}
function cfCampo($k, $rotulo, $ajuda = '', $tipo = 'text', $extra = '')
{
    return '<div class="campo-cf"><label for="f_' . h($k) . '">' . h($rotulo) . '</label>'
         . '<input id="f_' . h($k) . '" class="campo" type="' . $tipo . '" name="' . h($k) . '" value="' . h(conf($k)) . '" ' . $extra . '>'
         . ($ajuda ? '<small>' . $ajuda . '</small>' : '') . '</div>';
}
function cfTexto($k, $rotulo, $ajuda = '', $linhas = 2)
{
    return '<div class="campo-cf largo"><label for="f_' . h($k) . '">' . h($rotulo) . '</label>'
         . '<textarea id="f_' . h($k) . '" class="campo" name="' . h($k) . '" rows="' . (int)$linhas . '">' . h(conf($k)) . '</textarea>'
         . ($ajuda ? '<small>' . $ajuda . '</small>' : '') . '</div>';
}
function cfSegredo($k, $rotulo, $ajuda = '')
{
    $tem = conf($k) !== '';
    return '<div class="campo-cf"><label for="f_' . h($k) . '">' . h($rotulo) . ($tem ? ' <span class="ok-tag">configurado</span>' : '') . '</label>'
         . '<input id="f_' . h($k) . '" class="campo" type="password" name="' . h($k) . '" value="" placeholder="' . ($tem ? 'Deixe em branco para manter' : 'Não configurado') . '" autocomplete="new-password">'
         . ($tem ? '<label class="limpar"><input type="checkbox" name="_limpar[' . h($k) . ']" value="1"> apagar</label>' : '')
         . ($ajuda ? '<small>' . $ajuda . '</small>' : '') . '</div>';
}
function cfSelect($k, $rotulo, $opcoes, $ajuda = '', $extra = '')
{
    $h = '<div class="campo-cf"><label for="f_' . h($k) . '">' . h($rotulo) . '</label><select id="f_' . h($k) . '" class="campo" name="' . h($k) . '" ' . $extra . '>';
    foreach ($opcoes as $v => $t) {
        $h .= '<option value="' . h($v) . '" ' . ((string)conf($k) === (string)$v ? 'selected' : '') . '>' . h($t) . '</option>';
    }
    return $h . '</select>' . ($ajuda ? '<small>' . $ajuda . '</small>' : '') . '</div>';
}
function cfTeste($acao, $rotulo, $placeholder, $tipo = 'text')
{
    return '<form method="post" class="cf-teste"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="acao" value="' . h($acao) . '">'
         . '<input class="campo" type="' . $tipo . '" name="destino" placeholder="' . h($placeholder) . '"><button class="btn" type="submit">' . h($rotulo) . '</button></form>';
}
$dias = array(1 => 'Segunda', 2 => 'Terça', 3 => 'Quarta', 4 => 'Quinta', 5 => 'Sexta', 6 => 'Sábado', 7 => 'Domingo');
$horas = array();
for ($i = 6; $i <= 20; $i++) {
    $horas[$i] = sprintf('%02d:00', $i);
}
$inboxOpts = array('' => 'Escolha a caixa de WhatsApp');
foreach ($OPC['caixas'] as $o) {
    $inboxOpts[$o['id']] = $o['name'];
}
$status = array(
    'E-mail (SMTP)'        => smtpConfigurado(),
    'WhatsApp'             => waConfigurado(),
    'IA'                   => (bool)cfg('ia_api_key'),
    'Alerta de nota baixa' => confLigado('alerta_ativo'),
    'Resumo semanal'       => confLigado('resumo_ativo'),
    'Auditoria por IA'     => confLigado('qa_ativo'),
    'Pesquisa no WhatsApp' => csatWaPronto(),
);
?>
<style>
.cf-grade{display:grid;grid-template-columns:220px minmax(0,1fr);gap:24px;align-items:start}
.cf-indice{position:sticky;top:20px;display:flex;flex-direction:column;gap:2px;font-size:13.5px}
.cf-indice a{padding:7px 10px;border-radius:7px;color:var(--tinta-2);text-decoration:none}
.cf-indice a:hover{background:#e8edf4;color:var(--tinta)}
.cf-status{display:grid;grid-template-columns:repeat(auto-fit,minmax(170px,1fr));gap:10px;margin-bottom:16px}
.cf-status div{background:var(--cartao);border:1px solid var(--linha);border-radius:10px;padding:11px 14px;font-size:13px;display:flex;align-items:center;gap:8px}
.cf-status i{width:9px;height:9px;border-radius:50%;background:#b4bdcb;flex:none}
.cf-status .on i{background:#0aac23}
.cf-status span{color:var(--tinta-3);margin-left:auto;font-size:12px}
.cf-secao{margin-bottom:16px;padding:0;scroll-margin-top:16px}
.cf-cab{display:flex;justify-content:space-between;gap:20px;align-items:flex-start;padding:18px 22px;border-bottom:1px solid var(--linha-2)}
.cf-cab h2{font-family:var(--serif);font-weight:500;font-size:19px;margin:0 0 4px}
.cf-cab p{margin:0;color:var(--tinta-2);max-width:70ch;font-size:13.5px}
.cf-corpo{padding:18px 22px;display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px 20px;align-items:start}
.cf-corpo .largo{grid-column:1/-1}
.cf-corpo .linha-chaves{grid-column:1/-1;display:flex;flex-wrap:wrap;gap:10px 26px}
.cf-rodape{padding:14px 22px;border-top:1px solid var(--linha-2);display:flex;gap:10px;align-items:center;flex-wrap:wrap;background:#fafbfd;border-radius:0 0 12px 12px}
.campo-cf label{display:block;font-size:12.5px;font-weight:500;color:var(--tinta-2);margin-bottom:5px}
.campo-cf .campo{width:100%;max-width:none}
.campo-cf input.campo{background-image:none;padding-right:11px}
.campo-cf textarea.campo{background-image:none;padding:8px 11px;resize:vertical;font-family:var(--sans)}
.sub-cf{grid-column:1/-1;margin:10px 0 -4px;font-size:13px;font-weight:600;color:var(--tinta-2);border-top:1px solid var(--linha,rgba(127,127,127,.2));padding-top:12px}
.pill{display:inline-block;padding:2px 8px;border-radius:999px;border:1px solid var(--linha,rgba(127,127,127,.3));font-size:12px;margin:3px 2px 0 0}
.campo-cf small{display:block;color:var(--tinta-3);font-size:12px;margin-top:4px;line-height:1.45;overflow-wrap:anywhere}
.campo-cf .limpar{display:inline-flex;gap:5px;align-items:center;font-weight:400;font-size:12px;color:var(--tinta-3);margin-top:4px}
.ok-tag{font-size:11px;font-weight:600;color:#0a6b3c;background:#e6f4e8;padding:1px 7px;border-radius:999px;margin-left:4px}
.chave{display:inline-flex;align-items:center;gap:10px;cursor:pointer;font-size:13.5px;user-select:none}
.chave input{position:absolute;opacity:0;width:1px;height:1px}
.chave .trilho{width:36px;height:20px;border-radius:999px;background:#d3dae5;position:relative;transition:background .2s;flex:none}
.chave .trilho::after{content:"";position:absolute;top:2px;left:2px;width:16px;height:16px;border-radius:50%;background:#fff;box-shadow:0 1px 2px rgba(0,0,0,.2);transition:transform .2s}
.chave input:checked + .trilho{background:var(--pri)}
.chave input:checked + .trilho::after{transform:translateX(16px)}
.chave input:focus-visible + .trilho{outline:3px solid var(--pri-foco);outline-offset:2px}
.chave.grande{font-weight:600;white-space:nowrap}
.chave .t-on{display:none}.chave input:checked ~ .t-on{display:inline}.chave input:checked ~ .t-off{display:none}.chave .t-off{color:var(--tinta-3)}
.cf-teste{display:flex;gap:8px;align-items:center;margin-left:auto;flex-wrap:wrap}
.cf-teste .campo{width:230px;max-width:none;background-image:none}
.provedor{grid-column:1/-1;display:grid;grid-template-columns:repeat(auto-fill,minmax(240px,1fr));gap:16px 20px;padding:14px;border:1px dashed #d3dae5;border-radius:10px}
.provedor[hidden]{display:none}
.provedor .prov-nota{grid-column:1/-1;font-size:12.5px;color:var(--tinta-2);margin:0}
.log{width:100%;border-collapse:collapse;font-size:12.5px}
.log th{text-align:left;color:var(--tinta-3);font-weight:500;padding:0 8px 8px;border-bottom:1px solid var(--linha)}
.log td{padding:8px;border-bottom:1px solid var(--linha-2);vertical-align:top}
.cx-lista{grid-column:1/-1;display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:10px}
.cx-aviso{grid-column:1/-1;margin:0 0 4px;font-size:13px;color:var(--tinta-2);background:#fdf0dc;border-radius:8px;padding:9px 12px}
.cx{display:flex;gap:10px;align-items:flex-start;padding:11px 12px;border:1px solid var(--linha);border-radius:10px;cursor:pointer;background:#fff}
.cx:has(input:checked){border-color:var(--pri);background:var(--pri-claro)}
.cx input{margin-top:3px;width:16px;height:16px;accent-color:var(--pri)}
.cx-n b{display:block;font-weight:600;font-size:13.5px}
.cx-n small{display:block;color:var(--tinta-3);font-size:12px;margin-top:2px}
.cf-banco-st{flex:none;font-size:12.5px;font-weight:600;padding:3px 10px;border-radius:999px;white-space:nowrap;align-self:flex-start}
.cf-banco-st.ok{color:#0a6b3c;background:#e6f4e8}.cf-banco-st.pend{color:#8a4b08;background:#fdf0dc}
.log .ok{color:#0a6b3c;font-weight:600}.log .falha{color:var(--vermelho-2);font-weight:600}
@media (max-width:980px){
  .cf-grade{grid-template-columns:minmax(0,1fr)}
  .cf-indice{position:sticky;top:calc(52px + env(safe-area-inset-top));z-index:5;flex-direction:row;flex-wrap:nowrap;overflow-x:auto;scrollbar-width:none;
    margin:0 -16px;padding:8px 16px;background:var(--papel);border-bottom:1px solid var(--linha)}
  .cf-indice::-webkit-scrollbar{display:none}
  .cf-indice a{flex:none;white-space:nowrap;background:#fff;border:1px solid var(--linha);border-radius:999px;padding:6px 12px}
  .cf-cab{flex-direction:column;gap:10px}
  .cf-corpo{grid-template-columns:minmax(0,1fr)}
  .cf-teste{margin-left:0;width:100%}.cf-teste .campo{flex:1;width:auto;min-width:0}
  .cf-status{grid-template-columns:repeat(2,minmax(0,1fr))}
}
</style>

<div class="cf-status" data-tour="1" data-tour-titulo="O que está funcionando" data-tour-texto="Resumo do que está configurado e ligado. Verde é ligado e pronto para uso.">
  <?php foreach ($status as $rot => $on): ?><div class="<?= $on ? 'on' : '' ?>"><i></i><?= h($rot) ?><span><?= $on ? 'ligado' : 'desligado' ?></span></div><?php endforeach; ?>
</div>

<div class="cf-grade">
<nav class="cf-indice" aria-label="Seções das configurações">
  <a href="#geral">Geral</a><a href="#caixas">Caixas de entrada</a><a href="#metas">Metas</a><a href="#okr">Indicadores 2027</a><a href="#dias_excluidos">Dias fora dos indicadores</a><a href="#alerta">Alerta de nota baixa</a><a href="#resumo">Resumo semanal</a>
  <a href="#posvendas">Pós-vendas</a><a href="#qualidade">Auditoria por IA</a><a href="#temas">Problemas recorrentes</a>
  <a href="#email">E-mail (SMTP)</a><a href="#whatsapp">WhatsApp</a><a href="#csat_wa">Pesquisa no WhatsApp</a><a href="#envios">Histórico de envios</a><a href="#banco">Atualização do banco</a>
</nav>
<div>

<?php cfInicio('geral', 'Geral', 'Endereço do painel usado nos links dos e-mails e mensagens, e o que conta como nota baixa.'); cfCabFim(); ?>
  <?= cfCampo('painel_url', 'Endereço do painel', 'Ex.: https://appiasuporte.igut.med.br/auditoria_suporte/painel.php', 'url') ?>
  <?= cfSelect('csat_nota_corte', 'Nota baixa é até', array('1' => 'Nota 1', '2' => 'Nota 2', '3' => 'Nota 3'), 'Notas até este valor entram na auditoria.') ?>
  <div class="linha-chaves"><?= cfChave('guta_ativo', 'Mostrar o indicador da Guta no Diagnóstico') ?></div>
<?php cfFim(); ?>

<?php
$todasCaixas = trim((string)conf('caixas_auditadas')) === '';
$CANAIS = array('Channel::Whatsapp' => 'WhatsApp', 'Channel::Api' => 'API', 'Channel::WebWidget' => 'Chat do site', 'Channel::Email' => 'E-mail',
                'Channel::Telegram' => 'Telegram', 'Channel::FacebookPage' => 'Facebook', 'Channel::Instagram' => 'Instagram', 'Channel::Sms' => 'SMS',
                'Channel::TwilioSms' => 'Twilio', 'Channel::Line' => 'Line');
cfInicio('caixas', 'Caixas de entrada da auditoria', 'Só as caixas marcadas entram nos indicadores, na Qualidade, na fila de notas baixas, nos alertas e na leitura pela IA. '
    . 'O espelho do iTalk continua recebendo todas: ao marcar uma caixa depois, o histórico dela aparece na hora.'); cfCabFim(); ?>
  <input type="hidden" name="_l[caixas_auditadas]" value="1">
  <div class="cx-lista">
    <?php if ($todasCaixas): ?><p class="cx-aviso">Hoje <b>todas as caixas</b> estão na auditoria. Marque só as que devem entrar e salve.</p><?php endif; ?>
    <?php foreach ($CAIXAS_CFG as $cx): $on = !$todasCaixas && ($cx['marcada'] === true || $cx['marcada'] === 't'); ?>
      <label class="cx">
        <input type="checkbox" name="caixas_auditadas[]" value="<?= (int)$cx['id'] ?>"<?= $on ? ' checked' : '' ?>>
        <span class="cx-n"><b><?= h($cx['name']) ?></b><small><?= h(isset($CANAIS[$cx['channel_type']]) ? $CANAIS[$cx['channel_type']] : str_replace('Channel::', '', (string)$cx['channel_type'])) ?> · <?= num($cx['conversas_90d']) ?> conversas nos últimos 90 dias</small></span>
      </label>
    <?php endforeach; ?>
  </div>
<?php cfFim(); ?>

<?php cfInicio('metas', 'Metas', 'Cada indicador mostra se está dentro, perto (até 5% de distância) ou fora da meta.'); cfCabFim('metas_ativo'); ?>
  <?= cfCampo('meta_csat', 'CSAT médio mínimo', 'De 1 a 5. Ex.: 4,5', 'text', 'inputmode="decimal"') ?>
  <?= cfCampo('meta_1a_resposta_min', '1ª resposta máxima (minutos)', 'Mediana do tempo até a primeira resposta.', 'number', 'min="1"') ?>
  <?= cfCampo('meta_sem_reabrir_pct', 'Resolvidas sem reabrir, mínimo (%)', '', 'number', 'min="0" max="100"') ?>
  <?= cfCampo('meta_resolucao_real_pct', 'Resolvidas de fato pela IA, mínimo (%)', 'Mercado: 70% é a média, 80% é excelente.', 'number', 'min="0" max="100"') ?>
  <?= cfCampo('meta_qa', 'Nota de qualidade mínima (0 a 100)', '', 'number', 'min="0" max="100"') ?>
  <?= cfCampo('meta_notas_baixas_pct', 'Notas baixas, máximo (% das avaliações)', '', 'number', 'min="0" max="100"') ?>
<?php cfFim(); ?>

<?php cfInicio('okr', 'Indicadores 2027 (OKR)', 'Os 5 indicadores da tela inicial, com as regras de cálculo da diretoria. As metas e os pontos ainda em discussão ficam aqui: '
    . 'mudar um valor recalcula tudo na hora, inclusive o histórico.'); cfCabFim('okr_ativo'); ?>
  <p class="sub-cf">Metas</p>
  <?= cfCampo('meta_okr_csat', '1. CSAT mínimo (%)', 'Satisfeito + Muito Satisfeito, nota do cliente e da AuditorIA. Re-basear depois de 1 a 2 meses na escala nova.', 'text', 'inputmode="decimal"') ?>
  <?= cfCampo('meta_okr_encantamento', 'Encantamento mínimo (%)', 'Só Muito Satisfeito.', 'text', 'inputmode="decimal"') ?>
  <?= cfCampo('meta_okr_auditoria', '2. AuditorIA mínima (%)', 'Contatos que o cliente não avaliou, classificados pela IA.', 'text', 'inputmode="decimal"') ?>
  <?= cfCampo('meta_okr_qualidade', '3. Qualidade mínima (escore 0–100)', 'Média das notas dos contatos: técnica 40%, cordialidade 30%, clareza 30%.', 'text', 'inputmode="decimal"') ?>
  <?= cfCampo('meta_okr_tempo_h', '4. Tempo médio de resolução máximo (horas)', '', 'text', 'inputmode="decimal"') ?>
  <?= cfCampo('meta_okr_rpc', '5. RPC mínimo (%)', 'Resolvidos sem o cliente voltar com o mesmo problema.', 'text', 'inputmode="decimal"') ?>
  <p class="sub-cf">Regras</p>
  <?= cfCampo('okr_amostra_min', 'Amostra mínima', 'Com menos contatos que isto no período, o número aparece com aviso de "amostra pequena" e não conta para meta nem bônus.', 'number', 'min="1"') ?>
  <?= cfCampo('okr_janela_cliente_h', 'Prazo do cliente antes da AuditorIA (horas)', 'Depois deste prazo sem resposta, vale a classificação da IA. A nota do cliente sempre tem precedência.', 'number', 'min="0" max="168"') ?>
  <?= cfCampo('okr_rpc_dias', 'Janela de retorno do RPC (dias)', 'Se o mesmo cliente voltar com o mesmo problema nesse prazo, o 1º contato conta como não resolvido. O período só fecha depois desses dias.', 'number', 'min="1" max="30"') ?>
  <?= cfSelect('okr_incluir_guta', 'Conversas só com a Guta', array('0' => 'Ficam fora (só atendimento humano)', '1' => 'Entram no CSAT, no tempo e no RPC'), 'A Qualidade mede a conduta do atendente e nunca inclui a Guta.') ?>
  <?= cfSelect('okr_horas_uteis', 'Tempo de resolução em', array('1' => 'Horas úteis (expediente abaixo)', '0' => 'Horas corridas'), 'Em horas corridas, um contato aberto às 17h50 e resolvido de manhã conta cerca de 15 h.') ?>
  <?= cfCampo('okr_expediente_ini', 'Expediente: início', '', 'time') ?>
  <?= cfCampo('okr_expediente_fim', 'Expediente: fim', '', 'time') ?>
  <?= cfCampo('okr_expediente_dias', 'Dias de expediente', '1 = segunda ... 7 = domingo, separados por vírgula. Ex.: 1,2,3,4,5', 'text', 'pattern="[1-7](\s*,\s*[1-7])*"') ?>
  <?= cfCampo('okr_escala_inicio', 'Escala nova desde', 'Dia em que a pesquisa passou para Insatisfeito / Satisfeito / Muito Satisfeito. Marca a quebra de série no histórico.', 'date') ?>
  <p class="sub-cf">Calibração da IA</p>
  <?= cfSelect('okr_calib_aud_modo', 'AuditorIA: concordância com o cliente', array('positivo' => 'Positivo × negativo (Satisfeito e Muito Satisfeito juntos)', 'exata' => 'Mesma categoria'), 'Contatos com as duas vias: o cliente avaliou e a IA também leu a conversa (sem ver a nota).') ?>
  <?= cfCampo('okr_calib_aud_min', 'AuditorIA: concordância mínima (%)', 'Abaixo disso, o indicador aparece "sob calibração" e não conta para meta nem bônus.', 'number', 'min="0" max="100"') ?>
  <?= cfCampo('okr_calib_qa_pct', 'Qualidade: amostra da supervisora (%)', 'Parte dos contatos auditados que a supervisora confere por mês, na tela Calibração.', 'number', 'min="1" max="100"') ?>
  <?= cfCampo('okr_calib_qa_tolerancia', 'Qualidade: diferença aceita (pontos)', '|nota da IA − nota da supervisora| até este valor conta como concordância.', 'number', 'min="0" max="100"') ?>
  <?= cfCampo('okr_calib_qa_min', 'Qualidade: concordância mínima (%)', '', 'number', 'min="0" max="100"') ?>
<?php cfFim(); ?>

<section class="cf-secao painel" id="dias_excluidos">
  <div class="cf-cab"><div><h2>Dias fora dos indicadores</h2><p>Dias com o canal fora do ar, falha no disparo da pesquisa, queda de sistema ou mudança de nota fiscal. As conversas abertas nesses dias saem dos 5 indicadores, com o motivo registrado.</p></div></div>
  <div class="cf-corpo" style="display:block">
    <form method="post" style="display:flex;gap:10px;flex-wrap:wrap;align-items:flex-end;margin-bottom:14px">
      <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="dia_excluido_add">
      <div class="campo-cf"><label for="f_dx_dia">Dia</label><input id="f_dx_dia" class="campo" type="date" name="dia" required></div>
      <div class="campo-cf" style="flex:1;min-width:240px"><label for="f_dx_motivo">Motivo</label><input id="f_dx_motivo" class="campo" type="text" name="motivo" maxlength="200" required placeholder="Ex.: queda do sistema das 9h às 15h"></div>
      <button class="btn pri" type="submit">Tirar este dia</button>
    </form>
    <?php if ($DIAS_EXCLUIDOS): ?>
      <table class="log"><thead><tr><th>Dia</th><th>Motivo</th><th>Registrado por</th><th></th></tr></thead><tbody>
      <?php foreach ($DIAS_EXCLUIDOS as $dx): ?>
        <tr><td><?= date('d/m/Y', strtotime($dx['dia'])) ?></td><td><?= h($dx['motivo']) ?></td><td><?= h($dx['usuario']) ?>, <?= date('d/m H:i', strtotime($dx['criado_em'])) ?></td>
          <td><form method="post"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="dia_excluido_del"><input type="hidden" name="dia" value="<?= h($dx['dia']) ?>"><button class="btn" type="submit">Devolver aos indicadores</button></form></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php else: ?><p style="margin:0;color:var(--tinta-3)">Nenhum dia fora dos indicadores.</p><?php endif; ?>
  </div>
</section>

<?php cfInicio('alerta', 'Alerta de nota baixa', 'Avisa na hora (em até 5 minutos) quando um cliente dá nota baixa, com o comentário, a leitura da IA e o link da conversa. Só alerta notas que chegarem depois de ligado.'); cfCabFim('alerta_ativo'); ?>
  <?= cfSelect('alerta_nota_max', 'Alertar notas até', array('1' => 'Nota 1', '2' => 'Nota 2')) ?>
  <div class="linha-chaves"><?= cfChave('alerta_email', 'Por e-mail') ?><?= cfChave('alerta_whatsapp', 'Por WhatsApp') ?></div>
  <?= cfTexto('alerta_emails', 'E-mails que recebem', 'Separe por vírgula. Ex.: supervisor@igut.com.br, marcelo@igut.com.br') ?>
  <?= cfTexto('alerta_whatsapps', 'WhatsApps que recebem', 'Com DDD, separados por vírgula. Ex.: 11999998888') ?>
<?php cfFim(); ?>

<?php cfInicio('resumo', 'Resumo semanal', 'Toda semana, um e-mail com os números da semana anterior comparados à retrasada: conversas, resolução, 1ª resposta, CSAT, notas baixas, principais motivos e pendências.'); cfCabFim('resumo_ativo'); ?>
  <?= cfSelect('resumo_dia', 'Dia do envio', $dias) ?>
  <?= cfSelect('resumo_hora', 'A partir de', $horas) ?>
  <?= cfTexto('resumo_emails', 'E-mails que recebem', 'Ex.: marcelo@igut.com.br') ?>
  <div class="linha-chaves"><?= cfChave('resumo_whatsapp', 'Também enviar um resumo curto por WhatsApp') ?></div>
  <?= cfTexto('resumo_whatsapps', 'WhatsApps que recebem o resumo', '') ?>
<?php cfFim(cfTeste('testar_resumo', 'Enviar resumo de teste', 'e-mail para o teste', 'email')); ?>

<?php cfInicio('posvendas', 'Pós-vendas', 'Quando o supervisor clica em "Enviar ao pós-vendas" na auditoria, as notas avaliadas da semana vão por e-mail, com a planilha anexa. O pós-vendas registra o retorno de cada caso no painel.'); cfCabFim(); ?>
  <?= cfTexto('posvendas_emails', 'E-mails do pós-vendas', 'Sem e-mail configurado, o botão só marca como enviado e a planilha é baixada manualmente.') ?>
  <div class="linha-chaves"><?= cfChave('posvendas_whatsapp', 'Avisar também por WhatsApp') ?></div>
  <?= cfTexto('posvendas_whatsapps', 'WhatsApps do pós-vendas', '') ?>
<?php cfFim(); ?>

<?php cfInicio('qualidade', 'Auditoria de qualidade por IA', 'A IA lê as conversas encerradas, mesmo sem nota do cliente, e avalia resolução real, critérios de qualidade, falhas e risco de insatisfação. '
    . ($QA_STATUS['ok'] ? num($QA_STATUS['ok']) . ' conversas auditadas até agora' . ($QA_STATUS['ultima'] ? ', a última em ' . date('d/m \à\s H:i', strtotime($QA_STATUS['ultima'])) : '') . '.' : 'Nenhuma conversa auditada ainda.')); cfCabFim('qa_ativo'); ?>
  <?= cfCampo('qa_lote', 'Conversas por execução', 'O agendador roda a cada 5 minutos. 15 por execução ≈ 4.300 por dia.', 'number', 'min="1" max="100"') ?>
  <?= cfCampo('qa_amostra_pct', 'Amostra (%)', '100 = todas as conversas encerradas.', 'number', 'min="1" max="100"') ?>
  <?= cfCampo('qa_dias', 'Analisar conversas dos últimos (dias)', '', 'number', 'min="1" max="120"') ?>
  <?= cfCampo('qa_min_inatividade', 'Falta de interação (minutos)', 'Encerrar a conversa esse tempo ou mais depois da última mensagem conta como "por falta de interação".', 'number', 'min="1" max="240"') ?>
  <div class="linha-chaves"><?= cfChave('qa_para_fila', 'Conversas com risco alto e sem nota entram na auditoria do supervisor') ?></div>
  <div class="linha-chaves"><?= cfChave('qa_reclassificar', 'Reler as conversas já auditadas para detalhar o que aconteceu em cada uma (usa as sobras de cada execução)') ?></div>
<?php cfFim('<form method="post" style="margin-left:auto"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="acao" value="rodar_qa"><button class="btn" type="submit">Auditar 5 conversas agora</button></form>'); ?>

<?php cfInicio('temas', 'Problemas recorrentes de produto', 'Uma vez por dia a IA agrupa as notas baixas causadas pelo sistema em temas. Cada tema pode virar uma issue no GitHub, com os casos anexados.'); cfCabFim('temas_ativo'); ?>
  <?= cfCampo('temas_janela_dias', 'Considerar os últimos (dias)', '', 'number', 'min="7" max="120"') ?>
  <?= cfCampo('github_repo', 'Repositório no GitHub', 'Formato dono/repositório. Ex.: douglaspootz/igutclinicas') ?>
  <?= cfSegredo('github_token', 'Token do GitHub', 'Token com permissão de criar issues nesse repositório.') ?>
<?php cfFim('<form method="post" style="margin-left:auto"><input type="hidden" name="csrf" value="' . h(csrf()) . '"><input type="hidden" name="acao" value="rodar_temas"><button class="btn" type="submit">Agrupar agora</button></form>'); ?>
<?php if ($TEMAS_TODOS): ?>
  <div class="painel" style="margin:-8px 0 16px;overflow-x:auto">
    <table class="log"><thead><tr><th>Tema</th><th>Casos</th><th>Situação</th><th></th></tr></thead><tbody>
    <?php foreach ($TEMAS_TODOS as $t): ?>
      <tr><td><b><?= h($t['titulo']) ?></b><br><span style="color:var(--tinta-3)"><?= h($t['descricao']) ?></span></td><td><?= (int)$t['qtd'] ?></td>
        <td><?= $t['issue_url'] ? '<a href="' . h($t['issue_url']) . '" target="_blank" rel="noopener">Issue aberta</a>' : h(ucfirst($t['status'])) ?></td>
        <td><form method="post" style="display:flex;gap:6px"><input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="tema_status"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>">
          <?php if ($t['status'] !== 'resolvido'): ?><button class="btn" name="status" value="resolvido">Resolvido</button><?php endif; ?>
          <?php if ($t['status'] !== 'ignorado'): ?><button class="btn" name="status" value="ignorado">Ignorar</button><?php endif; ?>
          <?php if ($t['status'] === 'resolvido' || $t['status'] === 'ignorado'): ?><button class="btn" name="status" value="aberto">Reabrir</button><?php endif; ?></form></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
<?php endif; ?>

<?php cfInicio('email', 'E-mail (SMTP)', 'Servidor que envia os e-mails do painel. Use os dados do provedor de e-mail da empresa.'); cfCabFim(); ?>
  <?= cfCampo('smtp_host', 'Servidor SMTP', 'Ex.: smtp.gmail.com, smtp.office365.com') ?>
  <?= cfCampo('smtp_porta', 'Porta', '587 para TLS, 465 para SSL.', 'number') ?>
  <?= cfSelect('smtp_seguranca', 'Segurança', array('tls' => 'TLS (STARTTLS)', 'ssl' => 'SSL', 'nenhuma' => 'Nenhuma')) ?>
  <?= cfCampo('smtp_usuario', 'Usuário', 'Normalmente o próprio e-mail.') ?>
  <?= cfSegredo('smtp_senha', 'Senha', 'No Gmail e no Microsoft 365, use uma senha de app.') ?>
  <?= cfCampo('smtp_de_email', 'Remetente (e-mail)', 'Ex.: auditoria@igut.med.br', 'email') ?>
  <?= cfCampo('smtp_de_nome', 'Remetente (nome)') ?>
<?php cfFim(cfTeste('testar_email', 'Enviar e-mail de teste', 'e-mail para o teste', 'email')); ?>

<?php cfInicio('whatsapp', 'WhatsApp', 'Como as mensagens de WhatsApp são enviadas.'); cfCabFim(); ?>
  <?= cfSelect('wa_provedor', 'Provedor', array('italk' => 'Pelo próprio iTalk', 'evolution' => 'Evolution API', 'zapi' => 'Z-API', 'webhook' => 'Webhook (n8n, Make etc.)'), '', 'data-provedor') ?>
  <div class="provedor" data-p="italk">
    <p class="prov-nota">Usa uma caixa de WhatsApp do iTalk para mandar a mensagem. Atenção: na API oficial do WhatsApp, mensagens para quem não falou com a empresa nas últimas 24 horas exigem modelo aprovado e podem não ser entregues.</p>
    <?= cfSelect('wa_italk_inbox_id', 'Caixa de entrada do WhatsApp', $inboxOpts) ?>
  </div>
  <div class="provedor" data-p="evolution">
    <?= cfCampo('wa_evolution_url', 'Endereço da Evolution API', 'Ex.: https://evolution.suaempresa.com.br', 'url') ?>
    <?= cfCampo('wa_evolution_instancia', 'Instância') ?>
    <?= cfSegredo('wa_evolution_apikey', 'API key') ?>
  </div>
  <div class="provedor" data-p="zapi">
    <?= cfCampo('wa_zapi_instancia', 'ID da instância') ?>
    <?= cfSegredo('wa_zapi_token', 'Token da instância') ?>
    <?= cfSegredo('wa_zapi_client_token', 'Client-Token (segurança da conta)') ?>
  </div>
  <div class="provedor" data-p="webhook">
    <p class="prov-nota">O painel envia um POST com {"para": "5511999998888", "texto": "...", "tipo": "alerta"} para o endereço abaixo.</p>
    <?= cfCampo('wa_webhook_url', 'Endereço do webhook', '', 'url') ?>
  </div>
<?php cfFim(cfTeste('testar_whatsapp', 'Enviar WhatsApp de teste', 'número com DDD')); ?>

<?php
$cwConta = csatWaConta();
$cwOutra = $cwConta !== (int)cfg('account_id');
cfInicio('csat_wa', 'Pesquisa de satisfação no WhatsApp',
    'No lugar do link, o cliente avalia com um toque: <b>Muito Satisfeito</b>, <b>Satisfeito</b> ou <b>Insatisfeito</b> (escala 2027). Insatisfeito abre a lista de motivos e pede um comentário. '
    . 'Deixe o CSAT nativo da caixa <b>desligado</b> no iTalk para o cliente não receber as duas pesquisas. '
    . ($cwOutra ? '<br><b>Modo teste:</b> rodando na conta ' . (int)$cwConta . '. As notas dessa conta não entram nos indicadores.'
                : 'Na conta da auditoria, as notas entram nos indicadores, na fila de notas baixas e nos alertas.'));
cfCabFim('csat_wa_ativo'); ?>
  <?= cfCampo('csat_wa_conta_id', 'Conta do Chatwoot', 'Número da conta. Vazio = conta da auditoria (' . (int)cfg('account_id') . '). Use outra conta para testar antes.', 'text', 'inputmode="numeric" placeholder="' . (int)cfg('account_id') . '"') ?>
  <?= cfSegredo('csat_wa_api_token', 'Token de acesso dessa conta', 'Token de um administrador da conta acima (Perfil > Token de acesso). Vazio = token do config.php, que só vale para a conta ' . (int)cfg('account_id') . '.') ?>
  <?= cfCampo('csat_wa_caixas', 'Caixas que disparam a pesquisa', 'IDs das caixas de entrada, separados por vírgula (o número aparece na URL da caixa em Configurações > Caixas de Entrada).', 'text', 'placeholder="ex.: 12, 15"') ?>
  <?= cfCampo('telefones_teste', 'Telefones de teste', 'Números usados para testar (um por linha ou separados por vírgula). A pesquisa funciona para eles, mas as conversas e notas não entram em nenhum relatório. Para apagar o que já entrou: <code>php bin/limpar_testes.php --apagar</code>.') ?>
  <?= cfCampo('csat_wa_etiqueta', 'Só conversas com a etiqueta', 'Para testar sem atingir clientes: só dispara em conversas com esta etiqueta. Apague o campo para valer em todas as conversas das caixas.') ?>
  <?= cfSelect('csat_wa_envio', 'Enviar por', array('chatwoot' => 'Chatwoot (caixa na API oficial do WhatsApp)', 'uazapi' => 'uazapi (API não oficial)'), '', 'data-csatwa') ?>
  <div class="provedor csatwa-prov" data-p="chatwoot">
    <p class="prov-nota">A pergunta sai pela própria conversa no Chatwoot, como mensagem com botões (até 3 opções) ou lista (4 ou mais). Fica no histórico da conversa.</p>
  </div>
  <div class="provedor csatwa-prov" data-p="uazapi">
    <p class="prov-nota">Os botões saem direto pela uazapi (POST /send/menu). A resposta do cliente precisa chegar ao Chatwoot como mensagem com o texto do botão. Confira no primeiro teste.</p>
    <?= cfCampo('csat_wa_uazapi_url', 'Server URL da uazapi', 'Ex.: https://suaempresa.uazapi.com', 'url') ?>
    <?= cfSegredo('csat_wa_uazapi_token', 'Token da instância') ?>
  </div>
  <h4 class="sub-cf">1ª pergunta — atendimento (conta na nota do atendente)</h4>
  <?= cfTexto('csat_wa_texto', 'Pergunta inicial', 'Use {nome} (primeiro nome do cliente) e {agente} (nome do atendente).') ?>
  <?= cfTexto('csat_wa_notas', 'Opções de nota', 'Uma por linha: <code>Texto do botão|nota de 1 a 5</code>. Até 3 opções viram botões (até 20 caracteres cada); de 4 a 10 viram lista (até 24).', 4) ?>
  <?= cfCampo('csat_wa_motivo_ate', 'Pedir o motivo quando a nota for até', 'Na escala 2027 (😊 Muito Satisfeito 5 · 🙂 Satisfeito 4 · 😞 Insatisfeito 1), o valor 3 pede motivo só para Insatisfeito.', 'number', 'min="1" max="5"') ?>
  <?= cfTexto('csat_wa_motivos', 'Motivos', 'Um por linha (até 10, até 24 caracteres). Marque <code>|sistema</code> para não contar na nota do atendente e <code>|outro</code> para pedir que o cliente escreva. Deixe vazio para não perguntar o motivo.', 6) ?>
  <?= cfSelect('csat_wa_comentario', 'Pedir comentário', array('nunca' => 'Nunca (só no motivo "outro")', 'baixas' => 'Só nas notas baixas (depois do motivo)', 'altas' => 'Só nas notas boas', 'todas' => 'Em todas as notas')) ?>
  <h4 class="sub-cf">2ª pergunta — sistema / solução (não conta para o atendente)</h4>
  <div class="linha-chaves"><?= cfChave('csat_wa_p2_ativo', 'Fazer a 2ª pergunta depois da 1ª, para todos') ?></div>
  <?= cfTexto('csat_wa_p2_texto', 'Pergunta', 'Aceita {nome} e {agente}.') ?>
  <?= cfTexto('csat_wa_p2_notas', 'Opções de nota', 'Uma por linha: <code>Texto|nota de 1 a 5</code>. Com 5 opções vira lista (até 24 caracteres cada).', 5) ?>
  <?= cfCampo('csat_wa_p2_motivo_ate', 'Pedir o motivo quando a nota for até', 'Ex.: 3 = notas 1, 2 e 3 abrem a lista de motivos.', 'number', 'min="1" max="5"') ?>
  <?= cfTexto('csat_wa_p2_motivos', 'Motivos', 'Um por linha (até 24 caracteres). <code>|outro</code> pede para o cliente escrever. Vazio = sem motivo.', 5) ?>
  <?= cfSelect('csat_wa_p2_comentario', 'Pedir comentário', array('altas' => 'Só nas notas boas (acima do motivo)', 'baixas' => 'Só nas notas baixas (depois do motivo)', 'todas' => 'Em todas as notas', 'nunca' => 'Nunca (só no motivo "outro")')) ?>
  <?= cfTexto('csat_wa_p2_txt_motivos', 'Pergunta do motivo') ?>
  <?= cfCampo('csat_wa_p2_txt_lista_nota', 'Botão que abre a lista de notas', 'Até 20 caracteres.') ?>
  <?= cfCampo('csat_wa_p2_txt_lista_botao', 'Botão que abre a lista de motivos', 'Até 20 caracteres.') ?>
  <?= cfTexto('csat_wa_p2_txt_comentario_bom', 'Pedido de comentário (nota boa)') ?>
  <?= cfTexto('csat_wa_p2_txt_comentario', 'Pedido de comentário (nota baixa)') ?>
  <?= cfTexto('csat_wa_p2_txt_outro', 'Pedido de texto (motivo "outro")') ?>

  <h4 class="sub-cf">Respostas escritas e conversa</h4>
  <?= cfSelect('csat_wa_texto_livre', 'Se o cliente escrever em vez de clicar', array('ia' => 'IA interpreta ("foi excelente" vira nota)', 'palavras' => 'Palavras-chave (sem IA)', 'desligado' => 'Não interpreta: a pesquisa para e a mensagem fica com a equipe'),
      'Com IA: entende a nota, o motivo e se há um pedido novo. Usa a chave de IA do config.php' . (cfg('ia_api_key') ? '' : ' <b>(não configurada: vai usar palavras-chave)</b>') . '. Na dúvida, trata como atendimento.') ?>
  <?= cfSelect('csat_wa_apos_comentario', 'Depois do comentário, a conversa', array('auto' => 'Resolve, mas fica aberta se parecer pedido novo', 'resolver' => 'Sempre resolve de novo', 'aberta' => 'Sempre fica aberta com a equipe')) ?>
  <?= cfTexto('csat_wa_palavras_pedido', 'Palavras que indicam pedido novo', 'Para a opção automática: comentário com "?" ou com uma destas palavras deixa a conversa aberta. Separe por vírgula.') ?>

  <h4 class="sub-cf">Mensagens</h4>
  <?= cfTexto('csat_wa_txt_obrigado', 'Agradecimento (nota boa no atendimento)', 'Com a 2ª pergunta ligada, vai antes dela.') ?>
  <?= cfTexto('csat_wa_txt_motivos', 'Pergunta do motivo') ?>
  <?= cfCampo('csat_wa_txt_lista_botao', 'Botão que abre a lista de motivos', 'Até 20 caracteres. Na API oficial o Chatwoot usa o texto padrão dele.') ?>
  <?= cfCampo('csat_wa_txt_lista_nota', 'Botão que abre a lista de notas', 'Só quando houver 4 ou mais opções de nota. Até 20 caracteres.') ?>
  <?= cfTexto('csat_wa_txt_comentario', 'Pedido de comentário (nota baixa)') ?>
  <?= cfTexto('csat_wa_txt_comentario_bom', 'Pedido de comentário (nota boa)', 'Só quando "Pedir comentário" = em todas as notas.') ?>
  <?= cfTexto('csat_wa_txt_outro', 'Pedido de texto (motivo "outro")') ?>
  <?= cfTexto('csat_wa_txt_final', 'Agradecimento final', 'Fecha a pesquisa (depois da 2ª pergunta, quando ligada).') ?>
  <?= cfTexto('csat_wa_txt_lembrete', 'Lembrete', 'Aceita {nome} e {agente}. Reenvia os mesmos botões.') ?>

  <h4 class="sub-cf">Prazos e conversa</h4>
  <?= cfCampo('csat_wa_lembrete_horas', 'Lembrete depois de (horas)', '0 = sem lembrete.', 'number', 'min="0" max="23"') ?>
  <?= cfSelect('csat_wa_conversa_durante', 'Enquanto a pesquisa está aberta, a conversa fica', array(
      'adiada' => 'Adiada (a resposta cai na mesma conversa, sem criar conversa nova)',
      'resolvida' => 'Resolvida (em caixas que criam conversa nova, a resposta abre outra conversa)'),
      'Adiada: some da caixa de entrada da equipe e volta como resolvida quando a pesquisa termina ou vence. Nos indicadores conta como resolvida desde que o atendente resolveu. Não use "pendente": a regra de reabrir pendentes do iTalk reabre na hora.') ?>
  <?= cfCampo('csat_wa_repassar_url', 'Repassar pedidos para a Guta (URL do webhook dela)', 'Quando o cliente manda um assunto de verdade no meio da pesquisa, a mensagem é repassada para a Guta tratar como atendimento normal (sem a etiqueta da pesquisa). Use a mesma URL do webhook "IA Guta" da conta. Vazio = a conversa só fica aberta para a equipe.', 'url') ?>
  <?= cfSegredo('csat_wa_repassar_secret', 'Secret do webhook da Guta', 'Opcional. Se a Guta confere a assinatura do Chatwoot, use o secret do webhook "IA Guta".') ?>
  <?= cfCampo('csat_wa_intervalo_horas', 'Intervalo mínimo entre pesquisas (horas)', 'Uma pesquisa por atendimento. Se o mesmo cliente tiver outro atendimento resolvido antes desse tempo, não recebe outra. 0 = sem limite.', 'number', 'min="0" max="72" step="0.5"') ?>
  <?= cfCampo('csat_wa_validade_horas', 'Pesquisa vale por (horas)', 'Depois disso, sem resposta, ela encerra. Máximo 24 (janela do WhatsApp).', 'number', 'min="1" max="24"') ?>
  <?= cfCampo('csat_wa_comentario_min', 'Esperar o comentário por (minutos)', 'Depois disso a pesquisa encerra sem comentário.', 'number', 'min="5" max="240"') ?>
  <?= cfCampo('csat_wa_etiqueta_pesquisa', 'Etiqueta enquanto a pesquisa está aberta', 'Entra quando a pesquisa sai e sai quando termina. Use nas regras da Guta e das automações para ignorar respostas da pesquisa. Vazio = sem etiqueta.') ?>
  <?= cfSegredo('csat_wa_webhook_secret', 'Secret do webhook da conta de teste', 'Opcional. Só para a conta de teste; a conta da auditoria usa o webhook_secret do config.php.') ?>
  <div class="linha-chaves"><?= cfChave('csat_wa_pular_inatividade', 'Não enviar quando o atendente encerrou por falta de interação do cliente') ?></div>
  <p class="prov-nota" style="grid-column:1/-1">No webhook dessa conta no iTalk, marque também o evento <b>message_created</b>: é por ele que chegam as respostas.</p>
  <?php $cwProb = csatWaProblemas(); if ($cwProb): ?>
    <div class="falha" style="grid-column:1/-1"><b>A pesquisa não dispara enquanto isto não for corrigido:</b><br><?= implode('<br>', array_map('h', $cwProb)) ?></div>
  <?php endif; ?>
  <div class="prov-nota" style="grid-column:1/-1">
    <b>Prévia</b><br>
    <?php $pvNotas = csatWaNotas(); $pvMot = csatWaMotivos(); $pvTxt = csatWaTextos(); $pvAte = (int)csatWaConf('csat_wa_motivo_ate');
          $pvFmt = function ($ms) { return implode(' · ', array_map(function ($m) { return $m['titulo'] . ($m['sistema'] ? ' [sistema]' : '') . ($m['outro'] ? ' [escreve]' : ''); }, $ms)); }; ?>
    1. <?= h(csatWaTextoPergunta(array('contato_nome' => 'Maria Souza', 'agente_nome' => 'Ana Paula'), conf('csat_wa_texto'))) ?>
       <br>&nbsp;&nbsp;&nbsp;<?php foreach ($pvNotas as $n) { echo '<span class="pill">' . h($n['titulo']) . ' · ' . (int)$n['rating'] . '</span> '; } ?>
       <?= count($pvNotas) <= 3 ? '(botões)' : '(lista)' ?>
    <br>&nbsp;&nbsp;&nbsp;Nota até <?= $pvAte ?>: <?= $pvMot ? h($pvTxt['motivos']) . ' → ' . h($pvFmt($pvMot)) : 'sem motivo' ?>
    <br>&nbsp;&nbsp;&nbsp;Nota acima de <?= $pvAte ?>: <?= h($pvTxt['obrigado']) ?>
    <?php if (csatWaP2Ativa()): $pvN2 = csatWaNotas(2); $pvM2 = csatWaMotivos(2); $pvT2 = csatWaTextos(2); $pvA2 = (int)csatWaConf('csat_wa_p2_motivo_ate'); ?>
    <br>2. <?= h(csatWaConf('csat_wa_p2_texto')) ?>
       <br>&nbsp;&nbsp;&nbsp;<?php foreach ($pvN2 as $n) { echo '<span class="pill">' . h($n['titulo']) . '</span> '; } ?> <?= count($pvN2) <= 3 ? '(botões)' : '(lista)' ?>
    <br>&nbsp;&nbsp;&nbsp;Nota até <?= $pvA2 ?>: <?= $pvM2 ? h($pvT2['motivos']) . ' → ' . h($pvFmt($pvM2)) : 'sem motivo' ?>
    <br>&nbsp;&nbsp;&nbsp;Nota acima de <?= $pvA2 ?>: <?= csatWaPedeComentario(2, false) ? h($pvT2['comentario_bom']) : 'segue para o fim' ?>
    <?php endif; ?>
    <br><?= csatWaP2Ativa() ? '3' : '2' ?>. <?= h($pvTxt['final']) ?>
  </div>
<?php cfFim(cfTeste('testar_csat_wa', 'Enviar pesquisa agora', 'nº da conversa')); ?>
<?php $cr = $CSAT_WA['resumo']; if ($cr || $CSAT_WA['ultimas']): ?>
  <div class="painel" style="margin:-8px 0 16px;overflow-x:auto">
    <?php if ($cr): ?><p class="leg" style="margin:0 0 10px">Conta <?= (int)$cwConta ?>: <?= num($cr['enviadas']) ?> enviadas, <?= num($cr['respondidas']) ?> respondidas (<?= h($cr['taxa_resposta_pct'] !== null ? str_replace('.', ',', $cr['taxa_resposta_pct']) . '%' : '—') ?>)
      · notas 4–5: <?= num($cr['bom']) ?> · nota 3: <?= num($cr['regular']) ?> · notas 1–2: <?= num($cr['ruim']) ?> · <?= num($cr['com_comentario']) ?> com comentário<?= $cr['erros'] ? ' · <span style="color:var(--vermelho-2)">' . num($cr['erros']) . ' com erro</span>' : '' ?></p><?php endif; ?>
    <table class="log"><thead><tr><th>Enviada</th><th>Conversa</th><th>Cliente</th><th>Atendente</th><th>Etapa</th><th>Nota</th><th>Motivo / comentário</th><th>Sistema</th></tr></thead><tbody>
    <?php $ETAPAS = array('nota' => 'aguardando nota', 'motivo' => 'aguardando motivo', 'comentario' => 'aguardando comentário',
                          'nota2' => 'aguardando nota do sistema', 'motivo2' => 'aguardando motivo do sistema', 'comentario2' => 'aguardando comentário do sistema', 'concluida' => 'concluída',
                          'sem_resposta' => 'sem resposta', 'interrompida' => 'cliente mudou de assunto', 'erro' => 'erro no envio');
          foreach ($CSAT_WA['ultimas'] as $r): ?>
      <tr><td style="white-space:nowrap"><?= date('d/m H:i', strtotime($r['enviado_em'])) ?></td>
        <td><?= (int)$r['conversation_id'] ?></td><td><?= h($r['contato_nome']) ?></td><td><?= h($r['agente_nome']) ?></td>
        <td><?= h(isset($ETAPAS[$r['etapa']]) ? $ETAPAS[$r['etapa']] : $r['etapa']) ?><?= $r['erro'] ? '<br><span class="falha">' . h($r['erro']) . '</span>' : '' ?></td>
        <td style="white-space:nowrap"><?= $r['rating'] !== null ? h($r['nota_titulo'] ? $r['nota_titulo'] : $r['nota']) . ' · ' . (int)$r['rating'] . (strpos((string)$r['nota_origem'], 'texto') === 0 ? '<br><small>escrita (' . ($r['nota_origem'] === 'texto_ia' ? 'IA' : 'palavras') . ')</small>' : '') : '—' ?></td>
        <td><?= h($r['motivo']) ?><?= $r['comentario'] ? '<br><span style="color:var(--tinta-2)">“' . h($r['comentario']) . '”</span>' : '' ?></td>
        <td><?= $r['rating2'] !== null ? h($r['nota2_titulo']) : '—' ?><?= $r['motivo2'] ? '<br>' . h($r['motivo2']) : '' ?><?= $r['comentario2'] ? '<br><span style="color:var(--tinta-2)">“' . h($r['comentario2']) . '”</span>' : '' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table>
  </div>
<?php endif; ?>
<section class="cf-secao painel" id="banco">
  <?php $pend = sqlPendente(); $ultSql = sqlUltimaAplicacao(); ?>
  <div class="cf-cab"><div><h2>Atualização do banco</h2>
    <p>Quando o código do painel é atualizado, às vezes o banco também precisa de ajustes (tabelas e visões novas). O botão aplica esses ajustes com a própria conexão do painel. Pode clicar quantas vezes quiser: nada é apagado e o que já existe é mantido.</p></div>
    <span class="cf-banco-st <?= $pend ? 'pend' : 'ok' ?>"><?= $pend ? 'Atualização pendente' : 'Em dia' ?></span>
  </div>
  <div class="cf-corpo" style="display:block;font-size:13px;color:var(--tinta-2)">
    <?= $ultSql ? 'Última atualização em ' . h(date('d/m/Y \à\s H:i', strtotime($ultSql))) . '.' : 'Ainda não foi atualizado por aqui.' ?>
    <small style="display:block;color:var(--tinta-3);margin-top:4px;overflow-wrap:anywhere">Arquivos: <?= h(implode(', ', array_map('basename', sqlArquivos()))) ?></small>
  </div>
  <form class="cf-rodape" method="post" onsubmit="var b=this.querySelector('button');b.disabled=true;b.textContent='Atualizando...'">
    <input type="hidden" name="csrf" value="<?= h(csrf()) ?>"><input type="hidden" name="acao" value="atualizar_banco">
    <button class="btn <?= $pend ? 'pri' : '' ?>" type="submit">Atualizar banco agora</button>
  </form>
</section>

<section class="painel" id="envios">
  <h3 class="cab-painel">Histórico de envios</h3><p class="leg">Os 25 envios mais recentes, com o motivo quando algo falha</p>
  <?php if ($ENVIOS): ?>
  <div style="overflow-x:auto"><table class="log">
    <thead><tr><th>Quando</th><th>Tipo</th><th>Canal</th><th>Para</th><th>Assunto</th><th>Resultado</th></tr></thead><tbody>
    <?php foreach ($ENVIOS as $e): ?>
      <tr><td style="white-space:nowrap"><?= date('d/m H:i', strtotime($e['criado_em'])) ?></td><td><?= h($e['tipo']) ?></td><td><?= h($e['canal']) ?></td>
        <td><?= h($e['destino']) ?></td><td><?= h($e['assunto']) ?></td>
        <td><?= ($e['ok'] === true || $e['ok'] === 't') ? '<span class="ok">Enviado</span>' : '<span class="falha">Falhou</span><br><span style="color:var(--tinta-3)">' . h($e['erro']) . '</span>' ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <?php else: ?><div class="vazio">Nenhum envio ainda. Use os botões de teste para conferir a configuração.</div><?php endif; ?>
</section>

</div></div>
<script>
(function () {
  var sel = document.querySelector('select[data-provedor]'); if (!sel) return;
  var mostrar = function () { document.querySelectorAll('.provedor:not(.csatwa-prov)').forEach(function (p) { p.hidden = p.getAttribute('data-p') !== sel.value; }); };
  sel.addEventListener('change', mostrar); mostrar();
})();
(function () {
  var sel = document.querySelector('select[data-csatwa]'); if (!sel) return;
  var mostrar = function () { document.querySelectorAll('.csatwa-prov').forEach(function (p) { p.hidden = p.getAttribute('data-p') !== sel.value; }); };
  sel.addEventListener('change', mostrar); mostrar();
})();
</script>
