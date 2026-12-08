-- =====================================================================
-- 08 — Pesquisa no WhatsApp: perguntas, motivos e textos configuráveis no painel,
-- etiqueta enquanto a pesquisa está aberta e o que fazer depois do comentário.
-- Idempotente.
-- =====================================================================

INSERT INTO auditoria.config (chave, valor) VALUES
  -- opções de nota, uma por linha: "Texto do botão|nota de 1 a 5". Até 3 = botões; 4 a 10 = lista
  ('csat_wa_notas',           E'😊 Bom|5\n😐 Regular|3\n😞 Ruim|1'),
  ('csat_wa_motivo_ate',      '3'),        -- pede o motivo quando a nota for até este valor
  -- motivos, um por linha. "|sistema" = não conta na nota do atendente; "|outro" = pede para escrever
  ('csat_wa_motivos',         E'Demorou para responder\nNão resolveu\nExplicação confusa\nFui mal atendido\nErro/lentidão no sistema|sistema\nOutro motivo|outro'),
  ('csat_wa_comentario',      'baixas'),   -- baixas | todas | nunca
  ('csat_wa_apos_comentario', 'auto'),     -- resolver | aberta | auto (aberta só se parecer pedido novo)
  ('csat_wa_palavras_pedido', 'preciso, ajuda, consegue, conseguem, como faço, não consigo, nao consigo, urgente, poderia, podem, ainda está, ainda esta, continua'),
  ('csat_wa_etiqueta_pesquisa','pesquisa_csat'), -- etiqueta enquanto a pesquisa está aberta (Guta/bots podem ignorar)
  ('csat_wa_validade_horas',  '24'),
  ('csat_wa_txt_obrigado',    'Que bom! Obrigado pela avaliação 💙'),
  ('csat_wa_txt_motivos',     'Poxa, sentimos muito. O que aconteceu nesse atendimento?'),
  ('csat_wa_txt_lista_botao', 'Escolher motivo'),
  ('csat_wa_txt_lista_nota',  'Avaliar'),
  ('csat_wa_txt_comentario',  'Obrigado! Se quiser, conte em uma mensagem o que aconteceu. Isso nos ajuda a melhorar.'),
  ('csat_wa_txt_comentario_bom', 'Que bom! Quer deixar um comentário? É só escrever aqui.'),
  ('csat_wa_txt_outro',       'Pode contar em uma mensagem o que aconteceu?'),
  ('csat_wa_txt_final',       'Obrigado pelo retorno! Sua avaliação vai nos ajudar a melhorar o atendimento 💙'),
  ('csat_wa_txt_lembrete',    'Só um lembrete 🙂 Como foi o seu atendimento com {agente}?')
ON CONFLICT (chave) DO NOTHING;

ALTER TABLE auditoria.csat_whatsapp ADD COLUMN IF NOT EXISTS nota_titulo text;
UPDATE auditoria.csat_whatsapp SET nota_titulo = CASE nota WHEN 'bom' THEN '😊 Bom' WHEN 'regular' THEN '😐 Regular' WHEN 'ruim' THEN '😞 Ruim' END
WHERE nota_titulo IS NULL AND nota IS NOT NULL;

-- Resumo por faixa de nota (funciona com qualquer conjunto de opções)
CREATE OR REPLACE VIEW auditoria.vw_csat_whatsapp_resumo AS
SELECT conta_id,
       count(*)                                                    AS enviadas,
       count(*) FILTER (WHERE rating IS NOT NULL)                  AS respondidas,
       round(100.0 * count(*) FILTER (WHERE rating IS NOT NULL) / NULLIF(count(*), 0), 1) AS taxa_resposta_pct,
       count(*) FILTER (WHERE rating >= 4)                         AS bom,
       count(*) FILTER (WHERE rating = 3)                          AS regular,
       count(*) FILTER (WHERE rating <= 2)                         AS ruim,
       count(*) FILTER (WHERE comentario IS NOT NULL)              AS com_comentario,
       count(*) FILTER (WHERE etapa = 'interrompida')              AS interrompidas,
       count(*) FILTER (WHERE etapa = 'erro')                      AS erros
FROM auditoria.csat_whatsapp
GROUP BY conta_id;
