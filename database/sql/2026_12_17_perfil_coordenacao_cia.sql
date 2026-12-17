/*
 * NCIA - Perfil "COORDENAÇÃO CIA" (somente consulta) (SQL Server)
 *  - PERFIL 6: acompanhamento da Coordenação Interna de Ambulâncias. Consulta os
 *    chamados recebidos e as equipes assistenciais e de regulação, sem alterar nada
 *    (o sistema bloqueia qualquer gravação de quem tem apenas este perfil).
 *  - ACESSO do perfil às aplicações chamado_acompanhamento, equipe,
 *    equipe_regulacao e às telas de relatório (e aos menus-pai delas).
 * O ID 6 é fixo: corresponde a PerfilEnum::COORDENACAO_CIA no código.
 * Executar no banco da aplicação ANTES de publicar a versão.
 * Pode ser executado mais de uma vez: não duplica nem exclui registros.
 *
 * Após executar: vincular o perfil aos usuários da coordenação na tela de Usuários.
 */
SET NOCOUNT ON;
SET XACT_ABORT ON;

DECLARE @PERFIL_ID INT = 6;
DECLARE @PERFIL_NOME VARCHAR(100) = 'COORDENAÇÃO CIA';

BEGIN TRANSACTION;

/* 1) Perfil (ID fixo 6) */
IF EXISTS (SELECT 1 FROM dbo.PERFIL WHERE PERFIL_ID = @PERFIL_ID AND PERFIL_NOME <> @PERFIL_NOME)
BEGIN
    ROLLBACK TRANSACTION;
    RAISERROR('PERFIL_ID 6 já existe com outro nome. Ajuste PerfilEnum::COORDENACAO_CIA antes de prosseguir.', 16, 1);
    RETURN;
END

IF NOT EXISTS (SELECT 1 FROM dbo.PERFIL WHERE PERFIL_ID = @PERFIL_ID)
BEGIN
    SET IDENTITY_INSERT dbo.PERFIL ON;
    INSERT INTO dbo.PERFIL (PERFIL_ID, PERFIL_NOME, PERFIL_ATIVO)
    VALUES (@PERFIL_ID, @PERFIL_NOME, 1);
    SET IDENTITY_INSERT dbo.PERFIL OFF;

    PRINT 'Perfil COORDENAÇÃO CIA criado.';
END
ELSE
    PRINT 'Perfil COORDENAÇÃO CIA já existe. Nada a fazer.';

/* 2) Aplicações liberadas (e seus menus-pai, sem os quais o item não aparece no menu) */
DECLARE @APLICACOES TABLE (APLICACAO_ID INT PRIMARY KEY);

INSERT INTO @APLICACOES (APLICACAO_ID)
SELECT DISTINCT a.APLICACAO_ID
  FROM dbo.APLICACAO a
 WHERE a.APLICACAO_URL IN (
        'chamado_acompanhamento', 'chamado_acompanhamento/view',
        'equipe', 'equipe/view',
        'equipe_regulacao', 'equipe_regulacao/view')
    OR a.APLICACAO_URL LIKE 'relatorio/relatorio%'; -- telas do menu Relatórios

INSERT INTO @APLICACOES (APLICACAO_ID)
SELECT DISTINCT a.APLICACAO_PAI_ID
  FROM dbo.APLICACAO a
  JOIN @APLICACOES ap ON ap.APLICACAO_ID = a.APLICACAO_ID
 WHERE a.APLICACAO_PAI_ID IS NOT NULL
   AND NOT EXISTS (SELECT 1 FROM @APLICACOES x WHERE x.APLICACAO_ID = a.APLICACAO_PAI_ID);

INSERT INTO dbo.ACESSO (APLICACAO_ID, PERFIL_ID, ACESSO_ATIVO)
SELECT ap.APLICACAO_ID, @PERFIL_ID, 1
  FROM @APLICACOES ap
 WHERE NOT EXISTS (SELECT 1 FROM dbo.ACESSO acs
                    WHERE acs.APLICACAO_ID = ap.APLICACAO_ID
                      AND acs.PERFIL_ID = @PERFIL_ID);

PRINT CONCAT(@@ROWCOUNT, ' acesso(s) incluído(s) para o perfil COORDENAÇÃO CIA.');

COMMIT TRANSACTION;

/* 3) Conferência: devem aparecer Acompanhamento de chamados, Equipes, Equipes de Regulação, os relatórios e os menus-pai */
SELECT p.PERFIL_ID, p.PERFIL_NOME, a.APLICACAO_ID, a.APLICACAO_NOME, a.APLICACAO_URL,
       a.APLICACAO_PAI_ID, acs.ACESSO_ATIVO
  FROM dbo.PERFIL p
  JOIN dbo.ACESSO acs ON acs.PERFIL_ID = p.PERFIL_ID
  JOIN dbo.APLICACAO a ON a.APLICACAO_ID = acs.APLICACAO_ID
 WHERE p.PERFIL_ID = @PERFIL_ID
 ORDER BY a.APLICACAO_PAI_ID, a.APLICACAO_ORDEM;
