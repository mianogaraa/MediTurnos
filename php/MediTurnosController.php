<?php
class MediTurnosController {
    private $pdo;

    public function __construct(PDO $conexion) {
        $this->pdo = $conexion;
    }

    public function getTurnosHoy($id_medico = null) {
        if ($id_medico) {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total FROM turno WHERE fecha = CURDATE() AND id_medico = ?");
            $stmt->execute([$id_medico]);
        } else {
            $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total FROM turno WHERE fecha = CURDATE()");
            $stmt->execute();
        }
        return $stmt->fetch()['total'];
    }

    public function getTurnosRealizadosMes($id_medico = null) {
        if ($id_medico) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total FROM turno
                 WHERE estado = 'realizado'
                 AND MONTH(fecha) = MONTH(CURDATE())
                 AND YEAR(fecha) = YEAR(CURDATE())
                 AND id_medico = ?"
            );
            $stmt->execute([$id_medico]);
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total FROM turno
                 WHERE estado = 'realizado'
                 AND MONTH(fecha) = MONTH(CURDATE())
                 AND YEAR(fecha) = YEAR(CURDATE())"
            );
            $stmt->execute();
        }
        return $stmt->fetch()['total'];
    }

    public function getTurnosCanceladosMes($id_medico = null) {
        if ($id_medico) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total FROM turno
                 WHERE estado = 'cancelado'
                 AND MONTH(fecha) = MONTH(CURDATE())
                 AND YEAR(fecha) = YEAR(CURDATE())
                 AND id_medico = ?"
            );
            $stmt->execute([$id_medico]);
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total FROM turno
                 WHERE estado = 'cancelado'
                 AND MONTH(fecha) = MONTH(CURDATE())
                 AND YEAR(fecha) = YEAR(CURDATE())"
            );
            $stmt->execute();
        }
        return $stmt->fetch()['total'];
    }

    public function getTurnosPendientesHoy($id_medico = null) {
        if ($id_medico) {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total FROM turno
                 WHERE fecha = CURDATE() AND estado = 'pendiente' AND id_medico = ?"
            );
            $stmt->execute([$id_medico]);
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT COUNT(*) AS total FROM turno
                 WHERE fecha = CURDATE() AND estado = 'pendiente'"
            );
            $stmt->execute();
        }
        return $stmt->fetch()['total'];
    }

    public function getTotalPacientes() {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total FROM paciente");
        $stmt->execute();
        return $stmt->fetch()['total'];
    }

    public function getTotalMedicos() {
        $stmt = $this->pdo->prepare("SELECT COUNT(*) AS total FROM medicos");
        $stmt->execute();
        return $stmt->fetch()['total'];
    }

    public function getAgendaHoy($id_medico = null) {
        $sql = "SELECT * FROM vista_agenda WHERE fecha = CURDATE()";
        $params = [];
        if ($id_medico) {
            $sql .= " AND id_medico = :id_medico";
            $params[':id_medico'] = $id_medico;
        }
        $sql .= " GROUP BY id ORDER BY hora ASC LIMIT 50";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getProximosTurnosMedico($id_medico) {
        $stmt = $this->pdo->prepare(
            "SELECT t.id, t.fecha, t.hora, t.estado,
                    p.nombre AS paciente, p.dni,
                    c.numero AS consultorio, c.piso
             FROM turno t
             JOIN paciente p    ON t.id_paciente    = p.id
             JOIN consultorio c ON t.id_consultorio = c.id
             WHERE t.id_medico = :id_medico
             AND t.fecha >= CURDATE()
             AND t.estado = 'pendiente'
             ORDER BY t.fecha ASC, t.hora ASC
             LIMIT 10"
        );
        $stmt->execute([':id_medico' => $id_medico]);
        return $stmt->fetchAll();
    }

    public function getResumenMes($id_medico = null) {
        if ($id_medico) {
            $stmt = $this->pdo->prepare(
                "SELECT estado, COUNT(*) as total
                 FROM turno
                 WHERE MONTH(fecha) = MONTH(CURDATE())
                 AND YEAR(fecha) = YEAR(CURDATE())
                 AND id_medico = ?
                 GROUP BY estado"
            );
            $stmt->execute([$id_medico]);
        } else {
            $stmt = $this->pdo->prepare(
                "SELECT estado, COUNT(*) as total
                 FROM turno
                 WHERE MONTH(fecha) = MONTH(CURDATE())
                 AND YEAR(fecha) = YEAR(CURDATE())
                 GROUP BY estado"
            );
            $stmt->execute();
        }
        $rows = $stmt->fetchAll();
        $resumen = ['pendiente' => 0, 'confirmado' => 0, 'realizado' => 0, 'cancelado' => 0];
        foreach ($rows as $r) {
            $resumen[$r['estado']] = $r['total'];
        }
        return $resumen;
    }

    public function getAgendaFiltrada($fecha, $id_medico = null) {
        $sql = "SELECT * FROM vista_agenda WHERE fecha = :fecha";
        $params = [':fecha' => $fecha];
        if ($id_medico) {
            $sql .= " AND id_medico = :id_medico";
            $params[':id_medico'] = $id_medico;
        }
        $sql .= " GROUP BY id ORDER BY hora ASC";
        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    public function getTopMedicos() {
        $stmt = $this->pdo->prepare(
            "SELECT m.nombre, COUNT(*) as total
             FROM turno t
             JOIN medicos m ON t.id_medico = m.id
             WHERE MONTH(t.fecha) = MONTH(CURDATE())
             AND YEAR(t.fecha) = YEAR(CURDATE())
             AND t.estado != 'cancelado'
             GROUP BY t.id_medico
             ORDER BY total DESC
             LIMIT 5"
        );
        $stmt->execute();
        return $stmt->fetchAll();
    }

    public function getTurnosSemana($id_medico) {
        $stmt = $this->pdo->prepare(
            "SELECT t.id, t.fecha, t.hora, t.estado,
                    p.nombre AS paciente,
                    e.nombre AS especialidad,
                    c.numero AS consultorio
             FROM turno t
             JOIN paciente p    ON t.id_paciente    = p.id
             JOIN consultorio c ON t.id_consultorio = c.id
             LEFT JOIN `médico_especialidad` me ON me.id_medico = t.id_medico
             LEFT JOIN especialidad e           ON e.id = me.id_especialidad
             WHERE t.id_medico = :id_medico
             AND t.fecha BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 6 DAY)
             AND t.estado != 'cancelado'
             ORDER BY t.fecha ASC, t.hora ASC"
        );
        $stmt->execute([':id_medico' => $id_medico]);
        return $stmt->fetchAll();
    }
}