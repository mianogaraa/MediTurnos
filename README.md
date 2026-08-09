# MediTurnos 

Sistema de gestión de agenda médica desarrollado como proyecto universitario.

## Descripción

MediTurnos es una aplicación web que permite gestionar turnos médicos, pacientes y médicos en una clínica. Fue desarrollado como trabajo práctico para la materia Base de Datos II en la Universidad Champagnat (2026).

## Tecnologías

- **Backend:** PHP (MVC sin framework)
- **Base de datos:** MariaDB 10.4
- **Servidor:** XAMPP
- **Frontend:** HTML, CSS, JavaScript

## Funcionalidades

- 4 roles: Administrador, Recepcionista, Médico y Paciente
- Gestión de turnos (reservar, confirmar, cancelar, reprogramar)
- Registro y aprobación de pacientes
- Agenda médica con filtros por fecha y médico
- Dashboard con KPIs y reportes
- Stored procedure, triggers y vista en la base de datos
- Transacciones ACID en operaciones críticas

## Base de datos

- **Vista:** `vista_agenda` — consolida turno, paciente, médico, especialidad y consultorio
- **Stored Procedure:** `CancelarTurno` — invocado desde PHP con CALL
- **Triggers:** `trg_validar_horario`, `LogTurno`, `trg_auditoria_turno`
- **Transacciones:** en alta de médico, aprobación de pacientes, reprogramación de turnos y suspensión de agenda

## Autora

**Mia Nogara** — Estudiante de Licenciatura en Sistemas de Información, Universidad Champagnat
