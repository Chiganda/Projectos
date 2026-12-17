-- SisClinic VMC: instalação de raiz (estrutura, gatilhos e dados base).
-- Não contém dados de pacientes nem de funcionários.
-- Usar apenas numa instalação nova: se as tabelas já existirem, a importação pára.

CREATE DATABASE IF NOT EXISTS vmcdb CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE vmcdb;

/*M!999999\- enable the sandbox mode */ 

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*!40111 SET @OLD_SQL_NOTES=@@SQL_NOTES, SQL_NOTES=0 */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `auditoria` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) DEFAULT NULL,
  `acao` varchar(100) NOT NULL,
  `tabela` varchar(100) NOT NULL,
  `valor_anterior` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`valor_anterior`)),
  `valor_novo` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`valor_novo`)),
  `data_hora` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `id_utilizador` (`id_utilizador`),
  KEY `idx_auditoria_tabela` (`tabela`),
  KEY `idx_auditoria_data` (`data_hora`),
  CONSTRAINT `auditoria_ibfk_1` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `configuracao_iva` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `percentagem` decimal(5,2) NOT NULL CHECK (`percentagem` between 0 and 100),
  `data_inicio` date NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_iva_insert` AFTER INSERT ON `configuracao_iva` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (@id_utilizador_actual, 'INSERT', 'configuracao_iva',
        JSON_OBJECT('id', NEW.id, 'percentagem', NEW.percentagem,
                    'data_inicio', NEW.data_inicio, 'activo', NEW.activo));
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_iva_update` AFTER UPDATE ON `configuracao_iva` FOR EACH ROW BEGIN
    IF NOT (OLD.percentagem <=> NEW.percentagem
            AND OLD.data_inicio <=> NEW.data_inicio
            AND OLD.activo <=> NEW.activo) THEN
        INSERT INTO auditoria (id_utilizador, acao, tabela, valor_anterior, valor_novo)
        VALUES (@id_utilizador_actual, 'UPDATE', 'configuracao_iva',
            JSON_OBJECT('id', OLD.id, 'percentagem', OLD.percentagem,
                        'data_inicio', OLD.data_inicio, 'activo', OLD.activo),
            JSON_OBJECT('id', NEW.id, 'percentagem', NEW.percentagem,
                        'data_inicio', NEW.data_inicio, 'activo', NEW.activo));
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `configuracoes` (
  `id_configuracao` int(11) NOT NULL AUTO_INCREMENT,
  `chave` varchar(100) NOT NULL,
  `valor` text DEFAULT NULL,
  `grupo` varchar(50) NOT NULL,
  `descricao` varchar(255) DEFAULT NULL,
  `atualizado_por` int(11) DEFAULT NULL,
  `criado_em` timestamp NULL DEFAULT current_timestamp(),
  `atualizado_em` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_configuracao`),
  UNIQUE KEY `chave` (`chave`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_configuracoes_update` AFTER UPDATE ON `configuracoes` FOR EACH ROW BEGIN
    IF NOT (OLD.valor <=> NEW.valor) THEN
        INSERT INTO auditoria (id_utilizador, acao, tabela, valor_anterior, valor_novo)
        VALUES (@id_utilizador_actual, 'UPDATE', 'configuracoes',
            JSON_OBJECT('chave', OLD.chave, 'valor', OLD.valor),
            JSON_OBJECT('chave', NEW.chave, 'valor', NEW.valor));
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `consultas` (
  `id_consulta` int(11) NOT NULL AUTO_INCREMENT,
  `id_paciente` int(11) NOT NULL,
  `id_medico` int(11) NOT NULL,
  `data_consulta` date NOT NULL,
  `hora` time NOT NULL,
  `duracao_minutos` int(11) NOT NULL DEFAULT 30 CHECK (`duracao_minutos` > 0),
  `hora_fim` time GENERATED ALWAYS AS (addtime(`hora`,sec_to_time(`duracao_minutos` * 60))) STORED,
  `estado` enum('Marcada','Remarcada','Cancelada','Concluída') NOT NULL DEFAULT 'Marcada',
  `slot_activo` tinyint(4) GENERATED ALWAYS AS (if(`estado` = 'Cancelada',NULL,1)) STORED,
  `motivo` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_consulta`),
  UNIQUE KEY `uq_medico_horario_activo` (`id_medico`,`data_consulta`,`hora`,`slot_activo`),
  KEY `idx_consultas_data` (`data_consulta`),
  KEY `idx_consultas_estado` (`estado`),
  KEY `idx_consultas_medico_data_hora` (`id_medico`,`data_consulta`,`hora`,`hora_fim`),
  KEY `idx_consultas_paciente_data_hora` (`id_paciente`,`data_consulta`,`hora`,`hora_fim`),
  CONSTRAINT `consultas_ibfk_1` FOREIGN KEY (`id_paciente`) REFERENCES `pacientes` (`id_paciente`) ON UPDATE CASCADE,
  CONSTRAINT `consultas_ibfk_2` FOREIGN KEY (`id_medico`) REFERENCES `medicos` (`id_medico`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_consulta_valida_insert` BEFORE INSERT ON `consultas` FOR EACH ROW BEGIN
    DECLARE v_dia_semana VARCHAR(10)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci;

    DECLARE v_hora_fim TIME;
    DECLARE v_disponivel INT DEFAULT 0;
    DECLARE v_overlap_medico INT DEFAULT 0;
    DECLARE v_overlap_paciente INT DEFAULT 0;

    SET v_hora_fim = ADDTIME(
        NEW.hora,
        SEC_TO_TIME(NEW.duracao_minutos * 60)
    );

    SET v_dia_semana = CASE DAYOFWEEK(NEW.data_consulta)
        WHEN 1 THEN 'Domingo'
        WHEN 2 THEN 'Segunda'
        WHEN 3 THEN 'Terça'
        WHEN 4 THEN 'Quarta'
        WHEN 5 THEN 'Quinta'
        WHEN 6 THEN 'Sexta'
        WHEN 7 THEN 'Sábado'
    END;

    SELECT COUNT(*) INTO v_disponivel
    FROM disponibilidade_medicos
    WHERE id_medico = NEW.id_medico
      AND dia_semana = v_dia_semana
      AND hora_inicio <= NEW.hora
      AND hora_fim >= v_hora_fim;

    IF v_disponivel = 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'O horário da consulta está fora da disponibilidade do médico';
    END IF;

    SELECT COUNT(*) INTO v_overlap_medico
    FROM consultas
    WHERE id_medico = NEW.id_medico
      AND data_consulta = NEW.data_consulta
      AND estado <> 'Cancelada'
      AND hora < v_hora_fim
      AND hora_fim > NEW.hora;

    IF v_overlap_medico > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Já existe uma consulta marcada para este médico neste horário';
    END IF;

    SELECT COUNT(*) INTO v_overlap_paciente
    FROM consultas
    WHERE id_paciente = NEW.id_paciente
      AND data_consulta = NEW.data_consulta
      AND estado <> 'Cancelada'
      AND hora < v_hora_fim
      AND hora_fim > NEW.hora;

    IF v_overlap_paciente > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'O paciente já tem uma consulta marcada neste horário';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_consulta_valida_update` BEFORE UPDATE ON `consultas` FOR EACH ROW BEGIN
    DECLARE v_dia_semana VARCHAR(10)
        CHARACTER SET utf8mb4
        COLLATE utf8mb4_unicode_ci;

    DECLARE v_hora_fim TIME;
    DECLARE v_disponivel INT DEFAULT 0;
    DECLARE v_overlap_medico INT DEFAULT 0;
    DECLARE v_overlap_paciente INT DEFAULT 0;

    IF NEW.data_consulta <> OLD.data_consulta
       OR NEW.hora <> OLD.hora
       OR NEW.duracao_minutos <> OLD.duracao_minutos
       OR NEW.id_medico <> OLD.id_medico
       OR NEW.id_paciente <> OLD.id_paciente
    THEN

        SET v_hora_fim = ADDTIME(
            NEW.hora,
            SEC_TO_TIME(NEW.duracao_minutos * 60)
        );

        SET v_dia_semana = CASE DAYOFWEEK(NEW.data_consulta)
            WHEN 1 THEN 'Domingo'
            WHEN 2 THEN 'Segunda'
            WHEN 3 THEN 'Terça'
            WHEN 4 THEN 'Quarta'
            WHEN 5 THEN 'Quinta'
            WHEN 6 THEN 'Sexta'
            WHEN 7 THEN 'Sábado'
        END;

        SELECT COUNT(*) INTO v_disponivel
        FROM disponibilidade_medicos
        WHERE id_medico = NEW.id_medico
          AND dia_semana = v_dia_semana
          AND hora_inicio <= NEW.hora
          AND hora_fim >= v_hora_fim;

        IF v_disponivel = 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'O horário da consulta está fora da disponibilidade do médico';
        END IF;

        SELECT COUNT(*) INTO v_overlap_medico
        FROM consultas
        WHERE id_medico = NEW.id_medico
          AND data_consulta = NEW.data_consulta
          AND estado <> 'Cancelada'
          AND id_consulta <> OLD.id_consulta
          AND hora < v_hora_fim
          AND hora_fim > NEW.hora;

        IF v_overlap_medico > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Já existe uma consulta marcada para este médico neste horário';
        END IF;

        SELECT COUNT(*) INTO v_overlap_paciente
        FROM consultas
        WHERE id_paciente = NEW.id_paciente
          AND data_consulta = NEW.data_consulta
          AND estado <> 'Cancelada'
          AND id_consulta <> OLD.id_consulta
          AND hora < v_hora_fim
          AND hora_fim > NEW.hora;

        IF v_overlap_paciente > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'O paciente já tem uma consulta marcada neste horário';
        END IF;

    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_consultas_update` AFTER UPDATE ON `consultas` FOR EACH ROW BEGIN
    IF NOT (
        OLD.estado <=> NEW.estado
        AND OLD.data_consulta <=> NEW.data_consulta
        AND OLD.hora <=> NEW.hora
    ) THEN

        INSERT INTO auditoria (
            id_utilizador,
            acao,
            tabela,
            valor_anterior,
            valor_novo
        )
        VALUES (
            @id_utilizador_actual,
            'UPDATE',
            'consultas',
            JSON_OBJECT(
                'id_consulta', OLD.id_consulta,
                'estado', OLD.estado,
                'data_consulta', OLD.data_consulta,
                'hora', OLD.hora
            ),
            JSON_OBJECT(
                'id_consulta', NEW.id_consulta,
                'estado', NEW.estado,
                'data_consulta', NEW.data_consulta,
                'hora', NEW.hora
            )
        );

    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `dispensacoes` (
  `id_dispensacao` int(11) NOT NULL AUTO_INCREMENT,
  `id_prescricao` int(11) NOT NULL,
  `id_farmaceutico` int(11) NOT NULL,
  `data_dispensacao` datetime NOT NULL DEFAULT current_timestamp(),
  `estado` enum('Concluida','Cancelada') NOT NULL DEFAULT 'Concluida',
  `observacoes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_dispensacao`),
  KEY `idx_dispensacoes_prescricao` (`id_prescricao`),
  KEY `idx_dispensacoes_farmaceutico` (`id_farmaceutico`),
  KEY `idx_dispensacoes_data` (`data_dispensacao`),
  KEY `idx_dispensacoes_estado` (`estado`),
  CONSTRAINT `fk_dispensacoes_farmaceuticos` FOREIGN KEY (`id_farmaceutico`) REFERENCES `farmaceuticos` (`id_farmaceutico`) ON UPDATE CASCADE,
  CONSTRAINT `fk_dispensacoes_prescricoes` FOREIGN KEY (`id_prescricao`) REFERENCES `prescricoes` (`id_prescricao`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `disponibilidade_medicos` (
  `id_disponibilidade` int(11) NOT NULL AUTO_INCREMENT,
  `id_medico` int(11) NOT NULL,
  `dia_semana` enum('Segunda','Terça','Quarta','Quinta','Sexta','Sábado','Domingo') NOT NULL,
  `hora_inicio` time NOT NULL,
  `hora_fim` time NOT NULL,
  PRIMARY KEY (`id_disponibilidade`),
  UNIQUE KEY `uq_disponibilidade` (`id_medico`,`dia_semana`,`hora_inicio`),
  CONSTRAINT `disponibilidade_medicos_ibfk_1` FOREIGN KEY (`id_medico`) REFERENCES `medicos` (`id_medico`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_disponibilidade_sem_sobreposicao_insert` BEFORE INSERT ON `disponibilidade_medicos` FOR EACH ROW BEGIN
    DECLARE v_overlap INT DEFAULT 0;

    SELECT COUNT(*) INTO v_overlap
    FROM disponibilidade_medicos
    WHERE id_medico = NEW.id_medico
      AND dia_semana = NEW.dia_semana
      AND hora_inicio < NEW.hora_fim
      AND hora_fim > NEW.hora_inicio;

    IF v_overlap > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Este intervalo de disponibilidade sobrepõe-se a outro já existente para o médico';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_disponibilidade_sem_sobreposicao_update` BEFORE UPDATE ON `disponibilidade_medicos` FOR EACH ROW BEGIN
    DECLARE v_overlap INT DEFAULT 0;

    SELECT COUNT(*) INTO v_overlap
    FROM disponibilidade_medicos
    WHERE id_medico = NEW.id_medico
      AND dia_semana = NEW.dia_semana
      AND id_disponibilidade <> OLD.id_disponibilidade
      AND hora_inicio < NEW.hora_fim
      AND hora_fim > NEW.hora_inicio;

    IF v_overlap > 0 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Este intervalo de disponibilidade sobrepõe-se a outro já existente para o médico';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `especialidades` (
  `id_especialidade` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(100) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_especialidade`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `factura_sequencia` (
  `ano` int(11) NOT NULL,
  `ultimo_numero` int(11) NOT NULL DEFAULT 0,
  PRIMARY KEY (`ano`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `facturas` (
  `id_factura` int(11) NOT NULL AUTO_INCREMENT,
  `numero_factura` varchar(50) NOT NULL DEFAULT '',
  `id_paciente` int(11) NOT NULL,
  `id_consulta` int(11) DEFAULT NULL,
  `data_factura` date NOT NULL,
  `subtotal` decimal(10,2) NOT NULL DEFAULT 0.00 CHECK (`subtotal` >= 0),
  `percentagem_iva` decimal(5,2) NOT NULL DEFAULT 0.00 CHECK (`percentagem_iva` between 0 and 100),
  `valor_iva` decimal(10,2) NOT NULL DEFAULT 0.00 CHECK (`valor_iva` >= 0),
  `total` decimal(10,2) NOT NULL DEFAULT 0.00 CHECK (`total` >= 0),
  `estado` enum('Pendente','Parcialmente paga','Paga','Cancelada') NOT NULL DEFAULT 'Pendente',
  `caminho_pdf` varchar(255) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_factura`),
  UNIQUE KEY `numero_factura` (`numero_factura`),
  KEY `id_consulta` (`id_consulta`),
  KEY `idx_facturas_estado` (`estado`),
  KEY `idx_facturas_data` (`data_factura`),
  KEY `idx_facturas_paciente_data` (`id_paciente`,`data_factura`),
  CONSTRAINT `facturas_ibfk_1` FOREIGN KEY (`id_paciente`) REFERENCES `pacientes` (`id_paciente`) ON UPDATE CASCADE,
  CONSTRAINT `facturas_ibfk_2` FOREIGN KEY (`id_consulta`) REFERENCES `consultas` (`id_consulta`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_factura_numeracao_sequencial` BEFORE INSERT ON `facturas` FOR EACH ROW BEGIN
    DECLARE v_ano INT;
    DECLARE v_seq INT;

    IF NEW.numero_factura IS NULL OR NEW.numero_factura = '' THEN
        SET v_ano = YEAR(NEW.data_factura);

        INSERT INTO factura_sequencia (ano, ultimo_numero)
        VALUES (v_ano, 1)
        ON DUPLICATE KEY UPDATE ultimo_numero = ultimo_numero + 1;

        SELECT ultimo_numero INTO v_seq
        FROM factura_sequencia
        WHERE ano = v_ano;

        SET NEW.numero_factura = CONCAT('FT-', v_ano, '-', LPAD(v_seq, 6, '0'));
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_facturas_update` AFTER UPDATE ON `facturas` FOR EACH ROW BEGIN
    IF NOT (
        OLD.estado <=> NEW.estado
        AND OLD.total <=> NEW.total
    ) THEN

        INSERT INTO auditoria (
            id_utilizador,
            acao,
            tabela,
            valor_anterior,
            valor_novo
        )
        VALUES (
            @id_utilizador_actual,
            'UPDATE',
            'facturas',
            JSON_OBJECT(
                'id_factura', OLD.id_factura,
                'estado', OLD.estado,
                'total', OLD.total
            ),
            JSON_OBJECT(
                'id_factura', NEW.id_factura,
                'estado', NEW.estado,
                'total', NEW.total
            )
        );

    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `farmaceuticos` (
  `id_farmaceutico` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_farmaceutico`),
  UNIQUE KEY `uk_farmaceuticos_utilizador` (`id_utilizador`),
  CONSTRAINT `fk_farmaceuticos_utilizadores` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `historico_clinico` (
  `id_historico` int(11) NOT NULL AUTO_INCREMENT,
  `id_consulta` int(11) NOT NULL,
  `peso` decimal(5,2) DEFAULT NULL CHECK (`peso` > 0),
  `altura` decimal(4,2) DEFAULT NULL CHECK (`altura` > 0),
  `temperatura` decimal(4,1) DEFAULT NULL,
  `pressao` varchar(20) DEFAULT NULL,
  `diagnostico` text DEFAULT NULL,
  `tratamento` text DEFAULT NULL,
  `observacoes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_historico`),
  UNIQUE KEY `id_consulta` (`id_consulta`),
  CONSTRAINT `historico_clinico_ibfk_1` FOREIGN KEY (`id_consulta`) REFERENCES `consultas` (`id_consulta`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_historico_insert` AFTER INSERT ON `historico_clinico` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (@id_utilizador_actual, 'INSERT', 'historico_clinico',
        JSON_OBJECT('id_historico', NEW.id_historico, 'id_consulta', NEW.id_consulta));
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_historico_update` AFTER UPDATE ON `historico_clinico` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (@id_utilizador_actual, 'UPDATE', 'historico_clinico',
        JSON_OBJECT('id_historico', NEW.id_historico, 'id_consulta', NEW.id_consulta));
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `historico_dispensacoes` (
  `id_historico` int(11) NOT NULL AUTO_INCREMENT,
  `id_dispensacao` int(11) NOT NULL,
  `id_farmaceutico` int(11) NOT NULL,
  `estado_anterior` enum('Concluida','Cancelada') DEFAULT NULL,
  `estado_novo` enum('Concluida','Cancelada') NOT NULL,
  `motivo` text DEFAULT NULL,
  `data_registo` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_historico`),
  KEY `idx_hist_dispensacao` (`id_dispensacao`),
  KEY `idx_hist_farmaceutico` (`id_farmaceutico`),
  KEY `idx_hist_data` (`data_registo`),
  CONSTRAINT `fk_hist_dispensacao` FOREIGN KEY (`id_dispensacao`) REFERENCES `dispensacoes` (`id_dispensacao`) ON UPDATE CASCADE,
  CONSTRAINT `fk_hist_farmaceutico` FOREIGN KEY (`id_farmaceutico`) REFERENCES `farmaceuticos` (`id_farmaceutico`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `historico_validacao_exames` (
  `id_historico` int(11) NOT NULL AUTO_INCREMENT,
  `id_pedido` int(11) NOT NULL,
  `id_utilizador` int(11) DEFAULT NULL,
  `decisao` enum('Validado','Rejeitado') NOT NULL,
  `resultado_analisado` text DEFAULT NULL,
  `observacao` text DEFAULT NULL,
  `data_decisao` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_historico`),
  KEY `idx_historico_pedido` (`id_pedido`),
  KEY `idx_historico_utilizador` (`id_utilizador`),
  KEY `idx_historico_data` (`data_decisao`),
  CONSTRAINT `fk_historico_exame_pedido` FOREIGN KEY (`id_pedido`) REFERENCES `pedidos_exames` (`id_pedido`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_historico_exame_utilizador` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `itens_dispensacao` (
  `id_item_dispensacao` int(11) NOT NULL AUTO_INCREMENT,
  `id_dispensacao` int(11) NOT NULL,
  `id_item_prescricao` int(11) NOT NULL,
  `id_stock` int(11) NOT NULL,
  `quantidade` decimal(12,2) NOT NULL,
  `observacoes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_item_dispensacao`),
  KEY `idx_itens_dispensacao_dispensacao` (`id_dispensacao`),
  KEY `idx_itens_dispensacao_prescricao` (`id_item_prescricao`),
  KEY `idx_itens_dispensacao_stock` (`id_stock`),
  CONSTRAINT `fk_itens_dispensacao_dispensacoes` FOREIGN KEY (`id_dispensacao`) REFERENCES `dispensacoes` (`id_dispensacao`) ON UPDATE CASCADE,
  CONSTRAINT `fk_itens_dispensacao_prescricao` FOREIGN KEY (`id_item_prescricao`) REFERENCES `itens_prescricao` (`id_item_prescricao`) ON UPDATE CASCADE,
  CONSTRAINT `fk_itens_dispensacao_stock` FOREIGN KEY (`id_stock`) REFERENCES `stock_medicamentos` (`id_stock`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `itens_factura` (
  `id_item` int(11) NOT NULL AUTO_INCREMENT,
  `id_factura` int(11) NOT NULL,
  `descricao` varchar(200) NOT NULL,
  `quantidade` int(11) NOT NULL DEFAULT 1 CHECK (`quantidade` > 0),
  `preco` decimal(10,2) NOT NULL CHECK (`preco` >= 0),
  `subtotal` decimal(10,2) GENERATED ALWAYS AS (`quantidade` * `preco`) STORED,
  PRIMARY KEY (`id_item`),
  KEY `id_factura` (`id_factura`),
  CONSTRAINT `itens_factura_ibfk_1` FOREIGN KEY (`id_factura`) REFERENCES `facturas` (`id_factura`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `itens_prescricao` (
  `id_item_prescricao` int(11) NOT NULL AUTO_INCREMENT,
  `id_prescricao` int(11) NOT NULL,
  `nome_medicamento` varchar(150) NOT NULL,
  `dosagem` varchar(100) NOT NULL,
  `frequencia` varchar(150) NOT NULL,
  `duracao` varchar(100) NOT NULL,
  `quantidade` varchar(100) DEFAULT NULL,
  `instrucoes` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_item_prescricao`),
  KEY `idx_item_prescricao` (`id_prescricao`),
  CONSTRAINT `fk_item_prescricao` FOREIGN KEY (`id_prescricao`) REFERENCES `prescricoes` (`id_prescricao`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `medicamentos` (
  `id_medicamento` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) NOT NULL,
  `principio_activo` varchar(150) DEFAULT NULL,
  `dosagem` varchar(100) DEFAULT NULL,
  `forma_farmaceutica` varchar(100) DEFAULT NULL,
  `apresentacao` varchar(150) DEFAULT NULL,
  `unidade_medida` varchar(50) NOT NULL DEFAULT 'Unidade',
  `stock_minimo` decimal(12,2) NOT NULL DEFAULT 0.00,
  `estado` enum('Activo','Inactivo') NOT NULL DEFAULT 'Activo',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_medicamento`),
  KEY `idx_medicamentos_nome` (`nome`),
  KEY `idx_medicamentos_estado` (`estado`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `medicos` (
  `id_medico` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) NOT NULL,
  `id_especialidade` int(11) NOT NULL,
  `numero_ordem` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_medico`),
  UNIQUE KEY `id_utilizador` (`id_utilizador`),
  UNIQUE KEY `numero_ordem` (`numero_ordem`),
  KEY `id_especialidade` (`id_especialidade`),
  KEY `idx_medicos_deleted` (`deleted_at`),
  CONSTRAINT `medicos_ibfk_1` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `medicos_ibfk_2` FOREIGN KEY (`id_especialidade`) REFERENCES `especialidades` (`id_especialidade`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `movimentos_stock` (
  `id_movimento` int(11) NOT NULL AUTO_INCREMENT,
  `id_stock` int(11) NOT NULL,
  `id_farmaceutico` int(11) DEFAULT NULL,
  `tipo_movimento` enum('Entrada','Saida','Ajuste','Devolucao') NOT NULL,
  `quantidade` decimal(12,2) NOT NULL,
  `stock_anterior` decimal(12,2) NOT NULL,
  `stock_posterior` decimal(12,2) NOT NULL,
  `motivo` varchar(255) DEFAULT NULL,
  `observacoes` text DEFAULT NULL,
  `data_movimento` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_movimento`),
  KEY `idx_movimentos_stock` (`id_stock`),
  KEY `idx_movimentos_farmaceutico` (`id_farmaceutico`),
  KEY `idx_movimentos_data` (`data_movimento`),
  CONSTRAINT `fk_movimentos_farmaceutico` FOREIGN KEY (`id_farmaceutico`) REFERENCES `farmaceuticos` (`id_farmaceutico`) ON UPDATE CASCADE,
  CONSTRAINT `fk_movimentos_stock` FOREIGN KEY (`id_stock`) REFERENCES `stock_medicamentos` (`id_stock`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `notificacoes` (
  `id_notificacao` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) NOT NULL,
  `mensagem` text NOT NULL,
  `lida` tinyint(1) NOT NULL DEFAULT 0,
  `data_envio` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id_notificacao`),
  KEY `id_utilizador` (`id_utilizador`),
  KEY `idx_notificacoes_lida` (`lida`),
  CONSTRAINT `notificacoes_ibfk_1` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pacientes` (
  `id_paciente` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) NOT NULL,
  `bi` varchar(20) DEFAULT NULL,
  `sexo` enum('Masculino','Feminino') NOT NULL,
  `data_nascimento` date NOT NULL,
  `endereco` text DEFAULT NULL,
  `tipo_sanguineo` enum('A+','A-','B+','B-','AB+','AB-','O+','O-') DEFAULT NULL,
  `alergias` text DEFAULT NULL,
  `contacto_emergencia` varchar(100) DEFAULT NULL,
  `telefone_emergencia` varchar(30) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_paciente`),
  UNIQUE KEY `id_utilizador` (`id_utilizador`),
  UNIQUE KEY `bi` (`bi`),
  KEY `idx_pacientes_deleted` (`deleted_at`),
  CONSTRAINT `pacientes_ibfk_1` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_pacientes_valida_nascimento_insert` BEFORE INSERT ON `pacientes` FOR EACH ROW BEGIN
    IF NEW.data_nascimento > CURDATE()
       OR NEW.data_nascimento < DATE_SUB(CURDATE(), INTERVAL 130 YEAR) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Data de nascimento inválida';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_pacientes_valida_nascimento_update` BEFORE UPDATE ON `pacientes` FOR EACH ROW BEGIN
    IF NEW.data_nascimento > CURDATE()
       OR NEW.data_nascimento < DATE_SUB(CURDATE(), INTERVAL 130 YEAR) THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Data de nascimento inválida';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pagamentos` (
  `id_pagamento` int(11) NOT NULL AUTO_INCREMENT,
  `id_factura` int(11) NOT NULL,
  `valor_pago` decimal(10,2) NOT NULL CHECK (`valor_pago` > 0),
  `forma_pagamento` enum('Dinheiro','POS','Transferência','M-Pesa','e-Mola') NOT NULL,
  `data_pagamento` datetime NOT NULL,
  `id_utilizador` int(11) NOT NULL,
  `observacoes` text DEFAULT NULL,
  PRIMARY KEY (`id_pagamento`),
  KEY `id_factura` (`id_factura`),
  KEY `id_utilizador` (`id_utilizador`),
  KEY `idx_pagamentos_data` (`data_pagamento`),
  CONSTRAINT `pagamentos_ibfk_1` FOREIGN KEY (`id_factura`) REFERENCES `facturas` (`id_factura`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `pagamentos_ibfk_2` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_pagamento_valida_valor` BEFORE INSERT ON `pagamentos` FOR EACH ROW BEGIN
    DECLARE v_total  DECIMAL(10,2);
    DECLARE v_estado VARCHAR(30);
    DECLARE v_pago   DECIMAL(10,2);

    SELECT total, estado INTO v_total, v_estado
    FROM facturas
    WHERE id_factura = NEW.id_factura;

    IF v_estado = 'Cancelada' THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Não é possível registar pagamentos numa factura cancelada';
    END IF;

    SELECT COALESCE(SUM(valor_pago), 0) INTO v_pago
    FROM pagamentos
    WHERE id_factura = NEW.id_factura;

    IF (v_pago + NEW.valor_pago) > v_total THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Valor do pagamento excede o saldo em falta da factura';
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_pagamentos_insert` AFTER INSERT ON `pagamentos` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (
        NEW.id_utilizador,
        'INSERT',
        'pagamentos',
        JSON_OBJECT('id_factura', NEW.id_factura, 'valor_pago', NEW.valor_pago, 'forma_pagamento', NEW.forma_pagamento)
    );
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_factura_marca_paga` AFTER INSERT ON `pagamentos` FOR EACH ROW BEGIN
    DECLARE v_total DECIMAL(10,2);
    DECLARE v_pago DECIMAL(10,2);

    SELECT total INTO v_total FROM facturas WHERE id_factura = NEW.id_factura;
    SELECT COALESCE(SUM(valor_pago), 0) INTO v_pago FROM pagamentos WHERE id_factura = NEW.id_factura;

    IF v_pago >= v_total THEN
        UPDATE facturas SET estado = 'Paga' WHERE id_factura = NEW.id_factura;
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pedidos_consulta` (
  `id_pedido` int(11) NOT NULL AUTO_INCREMENT,
  `id_paciente` int(11) NOT NULL,
  `id_especialidade` int(11) NOT NULL,
  `data_preferida` date NOT NULL,
  `hora_preferida` time DEFAULT NULL,
  `motivo` text DEFAULT NULL,
  `estado` enum('Pendente','Aprovado','Rejeitado','Cancelado') NOT NULL DEFAULT 'Pendente',
  `observacoes_recepcao` text DEFAULT NULL,
  `id_consulta` int(11) DEFAULT NULL,
  `data_pedido` timestamp NULL DEFAULT current_timestamp(),
  `data_actualizacao` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_pedido`),
  KEY `fk_pedido_especialidade` (`id_especialidade`),
  KEY `fk_pedido_consulta` (`id_consulta`),
  KEY `idx_pedido_estado` (`estado`),
  KEY `idx_pedido_data` (`data_preferida`),
  KEY `idx_pedido_paciente` (`id_paciente`),
  CONSTRAINT `fk_pedido_consulta` FOREIGN KEY (`id_consulta`) REFERENCES `consultas` (`id_consulta`) ON DELETE SET NULL,
  CONSTRAINT `fk_pedido_especialidade` FOREIGN KEY (`id_especialidade`) REFERENCES `especialidades` (`id_especialidade`),
  CONSTRAINT `fk_pedido_paciente` FOREIGN KEY (`id_paciente`) REFERENCES `pacientes` (`id_paciente`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `pedidos_exames` (
  `id_pedido` int(11) NOT NULL AUTO_INCREMENT,
  `id_consulta` int(11) NOT NULL,
  `tipo_exame` varchar(150) NOT NULL,
  `descricao` text DEFAULT NULL,
  `data_pedido` datetime NOT NULL DEFAULT current_timestamp(),
  `estado` enum('Pendente','Em processamento','Aguardando validação','Validado','Rejeitado','Cancelado') NOT NULL DEFAULT 'Pendente',
  `resultado` text DEFAULT NULL,
  `id_utilizador_validacao` int(11) DEFAULT NULL,
  `data_validacao` datetime DEFAULT NULL,
  `observacao_validacao` text DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_pedido`),
  KEY `fk_pedidos_exames_consulta` (`id_consulta`),
  KEY `idx_pedidos_exames_estado` (`estado`),
  KEY `idx_pedidos_exames_data` (`data_pedido`),
  KEY `fk_pedidos_exames_validacao_utilizador` (`id_utilizador_validacao`),
  CONSTRAINT `fk_pedidos_exames_consulta` FOREIGN KEY (`id_consulta`) REFERENCES `consultas` (`id_consulta`) ON UPDATE CASCADE,
  CONSTRAINT `fk_pedidos_exames_validacao_utilizador` FOREIGN KEY (`id_utilizador_validacao`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_pedidos_exames_insert` AFTER INSERT ON `pedidos_exames` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (@id_utilizador_actual, 'INSERT', 'pedidos_exames',
        JSON_OBJECT('id_pedido', NEW.id_pedido, 'id_consulta', NEW.id_consulta,
                    'estado', NEW.estado));
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_pedidos_exames_update` AFTER UPDATE ON `pedidos_exames` FOR EACH ROW BEGIN
    IF NOT (OLD.estado <=> NEW.estado) THEN
        INSERT INTO auditoria (id_utilizador, acao, tabela, valor_anterior, valor_novo)
        VALUES (@id_utilizador_actual, 'UPDATE', 'pedidos_exames',
            JSON_OBJECT('id_pedido', OLD.id_pedido, 'estado', OLD.estado),
            JSON_OBJECT('id_pedido', NEW.id_pedido, 'estado', NEW.estado));
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `perfis` (
  `id_perfil` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(50) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_perfil`),
  UNIQUE KEY `nome` (`nome`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `prescricoes` (
  `id_prescricao` int(11) NOT NULL AUTO_INCREMENT,
  `id_consulta` int(11) NOT NULL,
  `data_prescricao` date NOT NULL,
  `observacoes` text DEFAULT NULL,
  `estado` enum('Activa','Cancelada') NOT NULL DEFAULT 'Activa',
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_prescricao`),
  KEY `idx_prescricao_consulta` (`id_consulta`),
  KEY `idx_prescricao_data` (`data_prescricao`),
  KEY `idx_prescricao_estado` (`estado`),
  CONSTRAINT `fk_prescricao_consulta` FOREIGN KEY (`id_consulta`) REFERENCES `consultas` (`id_consulta`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_prescricoes_insert` AFTER INSERT ON `prescricoes` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (@id_utilizador_actual, 'INSERT', 'prescricoes',
        JSON_OBJECT('id_prescricao', NEW.id_prescricao, 'id_consulta', NEW.id_consulta,
                    'estado', NEW.estado));
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_prescricoes_update` AFTER UPDATE ON `prescricoes` FOR EACH ROW BEGIN
    IF NOT (OLD.estado <=> NEW.estado) THEN
        INSERT INTO auditoria (id_utilizador, acao, tabela, valor_anterior, valor_novo)
        VALUES (@id_utilizador_actual, 'UPDATE', 'prescricoes',
            JSON_OBJECT('id_prescricao', OLD.id_prescricao, 'estado', OLD.estado),
            JSON_OBJECT('id_prescricao', NEW.id_prescricao, 'estado', NEW.estado));
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `recepcionistas` (
  `id_recepcionista` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) NOT NULL,
  PRIMARY KEY (`id_recepcionista`),
  UNIQUE KEY `id_utilizador` (`id_utilizador`),
  CONSTRAINT `recepcionistas_ibfk_1` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `servicos` (
  `id_servico` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) NOT NULL,
  `preco` decimal(10,2) NOT NULL,
  `activo` tinyint(1) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id_servico`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_servicos_insert` AFTER INSERT ON `servicos` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (@id_utilizador_actual, 'INSERT', 'servicos',
        JSON_OBJECT('id_servico', NEW.id_servico, 'nome', NEW.nome,
                    'preco', NEW.preco, 'activo', NEW.activo));
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_servicos_update` AFTER UPDATE ON `servicos` FOR EACH ROW BEGIN
    IF NOT (OLD.nome <=> NEW.nome AND OLD.preco <=> NEW.preco AND OLD.activo <=> NEW.activo) THEN
        INSERT INTO auditoria (id_utilizador, acao, tabela, valor_anterior, valor_novo)
        VALUES (@id_utilizador_actual, 'UPDATE', 'servicos',
            JSON_OBJECT('id_servico', OLD.id_servico, 'nome', OLD.nome,
                        'preco', OLD.preco, 'activo', OLD.activo),
            JSON_OBJECT('id_servico', NEW.id_servico, 'nome', NEW.nome,
                        'preco', NEW.preco, 'activo', NEW.activo));
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `stock_medicamentos` (
  `id_stock` int(11) NOT NULL AUTO_INCREMENT,
  `id_medicamento` int(11) NOT NULL,
  `lote` varchar(100) NOT NULL,
  `quantidade` decimal(12,2) NOT NULL DEFAULT 0.00,
  `data_fabrico` date DEFAULT NULL,
  `data_validade` date NOT NULL,
  `data_entrada` datetime NOT NULL DEFAULT current_timestamp(),
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id_stock`),
  UNIQUE KEY `uk_stock_medicamento_lote` (`id_medicamento`,`lote`),
  KEY `idx_stock_medicamento` (`id_medicamento`),
  KEY `idx_stock_validade` (`data_validade`),
  CONSTRAINT `fk_stock_medicamentos` FOREIGN KEY (`id_medicamento`) REFERENCES `medicamentos` (`id_medicamento`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tecnicos_laboratorio` (
  `id_tecnico` int(11) NOT NULL AUTO_INCREMENT,
  `id_utilizador` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_tecnico`),
  UNIQUE KEY `uk_tecnico_utilizador` (`id_utilizador`),
  KEY `idx_tecnico_deleted_at` (`deleted_at`),
  CONSTRAINT `fk_tecnico_utilizador` FOREIGN KEY (`id_utilizador`) REFERENCES `utilizadores` (`id_utilizador`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `tentativas_login` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `username` varchar(100) NOT NULL,
  `ip` varchar(45) NOT NULL,
  `data_hora` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tentativas` (`username`,`ip`,`data_hora`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8mb4 */;
CREATE TABLE `utilizadores` (
  `id_utilizador` int(11) NOT NULL AUTO_INCREMENT,
  `nome` varchar(150) NOT NULL,
  `email` varchar(150) NOT NULL,
  `telefone` varchar(30) DEFAULT NULL,
  `username` varchar(50) NOT NULL,
  `senha` varchar(255) NOT NULL,
  `foto` varchar(255) DEFAULT NULL,
  `id_perfil` int(11) NOT NULL,
  `created_at` timestamp NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  `deleted_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id_utilizador`),
  UNIQUE KEY `email` (`email`),
  UNIQUE KEY `username` (`username`),
  KEY `id_perfil` (`id_perfil`),
  KEY `idx_utilizadores_deleted` (`deleted_at`),
  CONSTRAINT `utilizadores_ibfk_1` FOREIGN KEY (`id_perfil`) REFERENCES `perfis` (`id_perfil`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_utilizadores_insert` AFTER INSERT ON `utilizadores` FOR EACH ROW BEGIN
    INSERT INTO auditoria (id_utilizador, acao, tabela, valor_novo)
    VALUES (@id_utilizador_actual, 'INSERT', 'utilizadores',
        JSON_OBJECT('id_utilizador', NEW.id_utilizador, 'username', NEW.username,
                    'id_perfil', NEW.id_perfil));
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
/*!50003 SET @saved_cs_client      = @@character_set_client */ ;
/*!50003 SET @saved_cs_results     = @@character_set_results */ ;
/*!50003 SET @saved_col_connection = @@collation_connection */ ;
/*!50003 SET character_set_client  = utf8mb4 */ ;
/*!50003 SET character_set_results = utf8mb4 */ ;
/*!50003 SET collation_connection  = utf8mb4_general_ci */ ;
/*!50003 SET @saved_sql_mode       = @@sql_mode */ ;
/*!50003 SET sql_mode              = 'NO_AUTO_VALUE_ON_ZERO' */ ;
DELIMITER ;;
/*!50003 CREATE*/  /*!50003 TRIGGER `trg_auditoria_utilizadores_update` AFTER UPDATE ON `utilizadores` FOR EACH ROW BEGIN
    IF NOT (OLD.id_perfil <=> NEW.id_perfil
            AND OLD.username <=> NEW.username
            AND OLD.deleted_at <=> NEW.deleted_at
            AND OLD.senha <=> NEW.senha) THEN
        INSERT INTO auditoria (id_utilizador, acao, tabela, valor_anterior, valor_novo)
        VALUES (@id_utilizador_actual, 'UPDATE', 'utilizadores',
            JSON_OBJECT('id_utilizador', OLD.id_utilizador, 'username', OLD.username,
                        'id_perfil', OLD.id_perfil, 'deleted_at', OLD.deleted_at),
            JSON_OBJECT('id_utilizador', NEW.id_utilizador, 'username', NEW.username,
                        'id_perfil', NEW.id_perfil, 'deleted_at', NEW.deleted_at,
                        'senha_alterada', NOT (OLD.senha <=> NEW.senha)));
    END IF;
END */;;
DELIMITER ;
/*!50003 SET sql_mode              = @saved_sql_mode */ ;
/*!50003 SET character_set_client  = @saved_cs_client */ ;
/*!50003 SET character_set_results = @saved_cs_results */ ;
/*!50003 SET collation_connection  = @saved_col_connection */ ;
SET @saved_cs_client     = @@character_set_client;
SET character_set_client = utf8mb4;
/*!50001 CREATE VIEW `vw_utilizadores_estado` AS SELECT
 1 AS `id_utilizador`,
  1 AS `nome`,
  1 AS `email`,
  1 AS `estado` */;
SET character_set_client = @saved_cs_client;
/*!50001 DROP VIEW IF EXISTS `vw_utilizadores_estado`*/;
/*!50001 SET @saved_cs_client          = @@character_set_client */;
/*!50001 SET @saved_cs_results         = @@character_set_results */;
/*!50001 SET @saved_col_connection     = @@collation_connection */;
/*!50001 SET character_set_client      = utf8mb4 */;
/*!50001 SET character_set_results     = utf8mb4 */;
/*!50001 SET collation_connection      = utf8mb4_general_ci */;
/*!50001 CREATE ALGORITHM=UNDEFINED */

/*!50001 VIEW `vw_utilizadores_estado` AS select `utilizadores`.`id_utilizador` AS `id_utilizador`,`utilizadores`.`nome` AS `nome`,`utilizadores`.`email` AS `email`,case when `utilizadores`.`deleted_at` is null then 'Activo' else 'Inactivo' end AS `estado` from `utilizadores` */;
/*!50001 SET character_set_client      = @saved_cs_client */;
/*!50001 SET character_set_results     = @saved_cs_results */;
/*!50001 SET collation_connection      = @saved_col_connection */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
/*!40111 SET SQL_NOTES=@OLD_SQL_NOTES */;


-- Dados base
SET NAMES utf8mb4;
/*M!999999\- enable the sandbox mode */ 
INSERT INTO `perfis` (`id_perfil`, `nome`, `created_at`, `updated_at`) VALUES (1,'administrador','2026-11-17 12:48:16','2026-11-17 12:48:16'),
(2,'recepcionista','2026-11-17 12:48:16','2026-11-17 12:48:16'),
(3,'médico','2026-11-17 12:48:16','2026-11-17 12:48:16'),
(4,'paciente','2026-11-17 12:48:16','2026-11-17 12:48:16'),
(5,'tecnico_laboratorio','2026-12-07 19:47:38','2026-12-07 19:47:38'),
(6,'farmaceutico','2026-12-07 19:47:38','2026-12-07 19:47:38');
INSERT INTO `especialidades` (`id_especialidade`, `nome`, `created_at`) VALUES (1,'Clínica Geral','2026-11-17 12:48:44'),
(3,'Ginecologia e Obstetrícia','2026-11-17 12:48:44'),
(4,'Medicina Interna','2026-11-17 12:48:44'),
(5,'Cardiologia','2026-11-17 12:48:44'),
(6,'Dermatologia','2026-11-17 12:48:44'),
(7,'Oftalmologia','2026-11-17 12:48:45'),
(8,'Estomatologia','2026-11-17 12:48:45'),
(9,'Otorino','2026-11-18 11:36:33');
INSERT INTO `servicos` (`id_servico`, `nome`, `preco`, `activo`) VALUES (1,'Consulta clinica',4999.94,1);
/*M!999999\- enable the sandbox mode */ 
INSERT INTO `configuracoes` (`id_configuracao`, `chave`, `valor`, `grupo`, `descricao`, `atualizado_por`, `criado_em`, `atualizado_em`) VALUES (1,'nome_instituicao','Centro de Saúde VMC','instituicao','Nome da instituição',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(2,'endereco','pontagea','instituicao','Endereço da instituição',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(3,'telefone','8888','instituicao','Contacto telefónico',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(4,'email','onfdon@vmc.com','instituicao','Endereço electrónico',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(5,'logotipo','public/uploads/logotipos/84c9a6e9d7963c38049bd2712b667096.png','instituicao','Caminho do logotipo',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(6,'nome_sistema','SisClinic VMC','sistema','Nome apresentado no sistema',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(7,'moeda','MT','regionalizacao','Moeda utilizada',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(8,'fuso_horario','Africa/Maputo','regionalizacao','Fuso horário do sistema',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(9,'formato_data','d/m/Y','regionalizacao','Formato de apresentação das datas',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10'),
(10,'duracao_consulta','30','consultas','Duração padrão das consultas em minutos',NULL,'2026-11-21 13:56:13','2026-11-22 07:24:10');
/*M!999999\- enable the sandbox mode */ 
INSERT INTO `configuracao_iva` (`id`, `percentagem`, `data_inicio`, `activo`, `created_at`) VALUES (2,5.00,'2026-11-19',1,'2026-11-19 13:11:01');
-- Administrador inicial (mudar a palavra-passe no primeiro acesso)
INSERT INTO utilizadores (nome,email,username,senha,id_perfil) VALUES ('Administrador','admin@vmc.local','admin','$2y$10$ZXI3CaxDPyr8GAAhtZg0oOY/FQigg/PCZGU3juIa2agOyA9nzVKO.',1);
