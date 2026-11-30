/*
 * SQL Server: permitir repetir etapas ao transferir um chamado para outra equipe.
 * Executar no banco da aplicação antes de disponibilizar a transferência.
 * Não altera nem exclui registros de atendimento. Pode ser executado novamente.
 * Mantém os nomes dos índices/constraints alterados, acrescentando o vínculo
 * às chaves únicas existentes por chamado/viagem e etapa.
 * Preservar esses índices em eventual reversão do código da aplicação.
 */
SET NOCOUNT ON;
SET XACT_ABORT ON;
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_PADDING ON;
SET ANSI_WARNINGS ON;
SET CONCAT_NULL_YIELDS_NULL ON;
SET ARITHABORT ON;
SET NUMERIC_ROUNDABORT OFF;

DECLARE @ObjetoId int = OBJECT_ID(N'CHAMADO_ATENDIMENTO_ETAPA', N'U');
IF @ObjetoId IS NULL
    THROW 50001, N'A tabela CHAMADO_ATENDIMENTO_ETAPA não foi encontrada no banco selecionado.', 1;

IF NOT EXISTS (SELECT 1 FROM sys.columns WHERE object_id = @ObjetoId AND name = N'CHAMADO_EQUIPE_ID')
    THROW 50002, N'A tabela deve possuir a coluna CHAMADO_EQUIPE_ID.', 1;

IF @@TRANCOUNT <> 0
    THROW 50003, N'Execute este script fora de uma transação já aberta.', 1;

DECLARE @Tabela nvarchar(517) = QUOTENAME(OBJECT_SCHEMA_NAME(@ObjetoId)) + N'.' + QUOTENAME(OBJECT_NAME(@ObjetoId));
DECLARE @IndiceId int, @Nome sysname, @Tipo tinyint, @Constraint bit;
DECLARE @Filtro nvarchar(max), @Chaves nvarchar(max), @Incluidas nvarchar(max), @Sql nvarchar(max);
DECLARE @PossuiUnicidadePorVinculo bit = 0;

BEGIN TRY
    BEGIN TRANSACTION;

    -- A lista estática não muda enquanto os índices são recriados.
    DECLARE indices_etapa CURSOR LOCAL STATIC READ_ONLY FOR
        SELECT i.index_id, i.name, i.type, i.is_unique_constraint, i.filter_definition
        FROM sys.indexes i
        WHERE i.object_id = @ObjetoId AND i.is_unique = 1 AND i.is_primary_key = 0
          AND EXISTS (
              SELECT 1 FROM sys.index_columns ic
              JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
              WHERE ic.object_id = i.object_id AND ic.index_id = i.index_id
                AND ic.is_included_column = 0 AND c.name = N'ATENDIMENTO_ETAPA_ID'
          );

    OPEN indices_etapa;
    FETCH NEXT FROM indices_etapa INTO @IndiceId, @Nome, @Tipo, @Constraint, @Filtro;
    WHILE @@FETCH_STATUS = 0
    BEGIN
        IF EXISTS (
            SELECT 1 FROM sys.index_columns ic
            JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
            WHERE ic.object_id = @ObjetoId AND ic.index_id = @IndiceId
              AND ic.is_included_column = 0 AND c.name = N'CHAMADO_EQUIPE_ID'
        )
            SET @PossuiUnicidadePorVinculo = 1;
        ELSE IF EXISTS (
            SELECT 1 FROM sys.index_columns ic
            JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
            WHERE ic.object_id = @ObjetoId AND ic.index_id = @IndiceId
              AND ic.is_included_column = 0 AND c.name IN (N'CHAMADO_ID', N'CHAMADO_VIAGEM_ID')
        )
        BEGIN
            IF @Tipo NOT IN (1, 2)
                THROW 50004, N'Foi encontrado um tipo de índice que requer ajuste manual.', 1;

            SELECT @Chaves = STUFF((
                SELECT N', ' + QUOTENAME(c.name) + CASE WHEN ic.is_descending_key = 1 THEN N' DESC' ELSE N' ASC' END
                FROM sys.index_columns ic
                JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
                WHERE ic.object_id = @ObjetoId AND ic.index_id = @IndiceId AND ic.is_included_column = 0
                ORDER BY ic.key_ordinal
                FOR XML PATH(''), TYPE
            ).value('.', 'nvarchar(max)'), 1, 2, N'') + N', [CHAMADO_EQUIPE_ID] ASC';

            SELECT @Incluidas = STUFF((
                SELECT N', ' + QUOTENAME(c.name)
                FROM sys.index_columns ic
                JOIN sys.columns c ON c.object_id = ic.object_id AND c.column_id = ic.column_id
                WHERE ic.object_id = @ObjetoId AND ic.index_id = @IndiceId
                  AND ic.is_included_column = 1 AND c.name <> N'CHAMADO_EQUIPE_ID'
                ORDER BY ic.index_column_id
                FOR XML PATH(''), TYPE
            ).value('.', 'nvarchar(max)'), 1, 2, N'');

            IF @Constraint = 1
                SET @Sql = N'ALTER TABLE ' + @Tabela + N' DROP CONSTRAINT ' + QUOTENAME(@Nome) + N';'
                    + N' ALTER TABLE ' + @Tabela + N' ADD CONSTRAINT ' + QUOTENAME(@Nome)
                    + N' UNIQUE ' + CASE WHEN @Tipo = 1 THEN N'CLUSTERED' ELSE N'NONCLUSTERED' END
                    + N' (' + @Chaves + N');';
            ELSE
                SET @Sql = N'DROP INDEX ' + QUOTENAME(@Nome) + N' ON ' + @Tabela + N';'
                    + N' CREATE UNIQUE ' + CASE WHEN @Tipo = 1 THEN N'CLUSTERED' ELSE N'NONCLUSTERED' END
                    + N' INDEX ' + QUOTENAME(@Nome) + N' ON ' + @Tabela + N' (' + @Chaves + N')'
                    + CASE WHEN NULLIF(@Incluidas, N'') IS NOT NULL THEN N' INCLUDE (' + @Incluidas + N')' ELSE N'' END
                    + CASE WHEN @Filtro IS NOT NULL THEN N' WHERE ' + @Filtro ELSE N'' END + N';';

            EXEC sys.sp_executesql @Sql;
            PRINT N'Índice ajustado: ' + QUOTENAME(@Nome);
            SET @PossuiUnicidadePorVinculo = 1;
        END;
        FETCH NEXT FROM indices_etapa INTO @IndiceId, @Nome, @Tipo, @Constraint, @Filtro;
    END;
    CLOSE indices_etapa;
    DEALLOCATE indices_etapa;

    IF @PossuiUnicidadePorVinculo = 0
    BEGIN
        SET @Sql = N'CREATE UNIQUE INDEX [UX_CHAMADO_ETAPA_VINCULO] ON ' + @Tabela
            + N' ([CHAMADO_EQUIPE_ID], [ATENDIMENTO_ETAPA_ID]) WHERE [CHAMADO_EQUIPE_ID] IS NOT NULL;';
        EXEC sys.sp_executesql @Sql;
        PRINT N'Índice criado: [UX_CHAMADO_ETAPA_VINCULO]';
    END;

    COMMIT TRANSACTION;
    PRINT N'Concluído: unicidade das etapas permite vínculos de equipes diferentes.';
END TRY
BEGIN CATCH
    IF CURSOR_STATUS('local', 'indices_etapa') >= 0 CLOSE indices_etapa;
    IF CURSOR_STATUS('local', 'indices_etapa') >= -1 DEALLOCATE indices_etapa;
    IF XACT_STATE() <> 0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;
