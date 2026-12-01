/*
 * SQL Server: alinhar o banco aos campos clínicos e de conselho tornados opcionais
 * (commit aa0f70b), que hoje geram erro 500 ao salvar.
 *  - ATUALIZACAO_CLINICA: temperatura, pressão arterial, frequência cardíaca,
 *    saturação O2 e conselho passam a aceitar NULL.
 *  - Número do conselho (ATUALIZACAO_CLINICA e CHAMADO): passa a aceitar NULL e
 *    50 caracteres (antes 6), conforme a validação da aplicação (max:50).
 * Executar no banco da aplicação. Não altera nem exclui registros. Só amplia
 * colunas (nunca reduz) e pode ser executado novamente.
 */
SET NOCOUNT ON;
SET XACT_ABORT ON;
SET ANSI_NULLS ON;
SET QUOTED_IDENTIFIER ON;
SET ANSI_PADDING ON;
SET ANSI_WARNINGS ON;

IF OBJECT_ID(N'ATUALIZACAO_CLINICA', N'U') IS NULL
    THROW 50001, N'A tabela ATUALIZACAO_CLINICA não foi encontrada no banco selecionado.', 1;
IF OBJECT_ID(N'CHAMADO', N'U') IS NULL
    THROW 50002, N'A tabela CHAMADO não foi encontrada no banco selecionado.', 1;
IF @@TRANCOUNT <> 0
    THROW 50003, N'Execute este script fora de uma transação já aberta.', 1;

DECLARE @Colunas TABLE (Tabela sysname, Coluna sysname, Tamanho int);
INSERT INTO @Colunas (Tabela, Coluna, Tamanho) VALUES
    (N'ATUALIZACAO_CLINICA', N'ATUALIZACAO_CLINICA_TEMPERATURA', 20),
    (N'ATUALIZACAO_CLINICA', N'ATUALIZACAO_CLINICA_PRESSAO_ARTERIAL', 20),
    (N'ATUALIZACAO_CLINICA', N'ATUALIZACAO_CLINICA_FREQUENCIA_CARDIACA', 20),
    (N'ATUALIZACAO_CLINICA', N'ATUALIZACAO_CLINICA_SATURACAO_O2', 20),
    (N'ATUALIZACAO_CLINICA', N'ATUALIZACAO_CLINICA_CONSELHO', 5),
    (N'ATUALIZACAO_CLINICA', N'ATUALIZACAO_CLINICA_NUMERO_CONSELHO', 50),
    (N'CHAMADO', N'CHAMADO_NUMERO_CONSELHO', 50);

DECLARE @Tabela sysname, @Coluna sysname, @Tamanho int, @Tipo sysname, @Atual int, @Nulo varchar(3), @Sql nvarchar(max);

BEGIN TRY
    BEGIN TRANSACTION;

    DECLARE colunas CURSOR LOCAL STATIC READ_ONLY FOR SELECT Tabela, Coluna, Tamanho FROM @Colunas;
    OPEN colunas;
    FETCH NEXT FROM colunas INTO @Tabela, @Coluna, @Tamanho;
    WHILE @@FETCH_STATUS = 0
    BEGIN
        SELECT @Tipo = DATA_TYPE, @Atual = CHARACTER_MAXIMUM_LENGTH, @Nulo = IS_NULLABLE
        FROM INFORMATION_SCHEMA.COLUMNS
        WHERE TABLE_NAME = @Tabela AND COLUMN_NAME = @Coluna;

        IF @@ROWCOUNT = 0
            THROW 50004, N'Coluna esperada não encontrada. Verifique o banco selecionado.', 1;
        IF @Tipo NOT IN (N'varchar', N'nvarchar')
            THROW 50005, N'Tipo de coluna inesperado. Ajuste manual necessário.', 1;

        -- Nunca reduz: mantém o tamanho atual se já for maior (ou MAX = -1).
        IF @Atual = -1 OR @Atual > @Tamanho SET @Tamanho = @Atual;

        IF @Nulo = 'NO' OR @Atual <> @Tamanho
        BEGIN
            SET @Sql = N'ALTER TABLE ' + QUOTENAME(@Tabela) + N' ALTER COLUMN ' + QUOTENAME(@Coluna) + N' '
                + @Tipo + N'(' + CASE WHEN @Tamanho = -1 THEN N'max' ELSE CAST(@Tamanho AS nvarchar(10)) END + N') NULL;';
            EXEC sys.sp_executesql @Sql;
            PRINT N'Coluna ajustada: ' + @Tabela + N'.' + @Coluna;
        END;

        FETCH NEXT FROM colunas INTO @Tabela, @Coluna, @Tamanho;
    END;
    CLOSE colunas;
    DEALLOCATE colunas;

    COMMIT TRANSACTION;
    PRINT N'Concluído: campos clínicos e de conselho aceitam NULL e número do conselho com até 50 caracteres.';
END TRY
BEGIN CATCH
    IF CURSOR_STATUS('local', 'colunas') >= 0 CLOSE colunas;
    IF CURSOR_STATUS('local', 'colunas') >= -1 DEALLOCATE colunas;
    IF XACT_STATE() <> 0 ROLLBACK TRANSACTION;
    THROW;
END CATCH;
