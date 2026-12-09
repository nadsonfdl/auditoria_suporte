-- =====================================================================
-- 17 — Telefones de teste: conversas e pesquisas desses números não entram nos relatórios.
-- Config "telefones_teste" (vários separados por vírgula/espaço). A pesquisa continua funcionando
-- para eles (dá para testar), mas nada vai para o espelho, eventos, CSAT ou painel da pesquisa.
-- Para apagar o que já entrou: php bin/limpar_testes.php (mostra) e --apagar (apaga). Idempotente.
-- =====================================================================
INSERT INTO auditoria.config (chave, valor) VALUES ('telefones_teste', '') ON CONFLICT (chave) DO NOTHING;

-- só dígitos, sem 55 e sem o 9 do celular: +55 61 9 1018-1337 e 6110181337 ficam iguais
CREATE OR REPLACE FUNCTION auditoria.tel_norm(t text) RETURNS text LANGUAGE sql IMMUTABLE AS $$
  SELECT CASE WHEN length(d) = 11 AND substr(d, 3, 1) = '9' THEN substr(d, 1, 2) || substr(d, 4) ELSE d END
  FROM (SELECT CASE WHEN length(x) >= 12 AND x LIKE '55%' THEN substr(x, 3) ELSE x END AS d
        FROM (SELECT regexp_replace(coalesce(t, ''), '\D', '', 'g') AS x) a) b
$$;

CREATE OR REPLACE FUNCTION auditoria.telefone_teste(t text) RETURNS boolean LANGUAGE sql STABLE AS $$
  SELECT auditoria.tel_norm(t) <> '' AND EXISTS (
    SELECT 1 FROM regexp_split_to_table(coalesce(auditoria.cfg('telefones_teste'), ''), '[,;\n]+') x
    WHERE x <> '' AND auditoria.tel_norm(x) = auditoria.tel_norm(t))
$$;
