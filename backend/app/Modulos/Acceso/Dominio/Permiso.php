<?php

namespace App\Modulos\Acceso\Dominio;

/** Los permisos y su matriz base: los 16 del doc 17 y los de maestros y tarifas, que aprobó la dueña en diciembre de 2026. */
enum Permiso: string
{
    case VerViajes = 'VER_VIAJES';
    case ProgramarViajes = 'PROGRAMAR_VIAJES';
    case EmitirGre = 'EMITIR_GRE';
    case AnularGre = 'ANULAR_GRE';
    case RegistrarGasto = 'REGISTRAR_GASTO';
    case AprobarGasto = 'APROBAR_GASTO';
    case CerrarLiquidacion = 'CERRAR_LIQUIDACION';
    case ReabrirLiquidacion = 'REABRIR_LIQUIDACION';
    case EmitirFactura = 'EMITIR_FACTURA';
    case VerTarifas = 'VER_TARIFAS';
    case CambiarTarifa = 'CAMBIAR_TARIFA';
    case CambiarCosteo = 'CAMBIAR_COSTEO';
    case VerMargenes = 'VER_MARGENES';
    case OrdenesTaller = 'ORDENES_TALLER';
    case AlmacenRepuestos = 'ALMACEN_REPUESTOS';
    case Tesoreria = 'TESORERIA';
    case GestionarClientes = 'GESTIONAR_CLIENTES';
    case VerUnidades = 'VER_UNIDADES';
    case GestionarUnidades = 'GESTIONAR_UNIDADES';
    case GestionarConductores = 'GESTIONAR_CONDUCTORES';
    case VerRutas = 'VER_RUTAS';
    case GestionarRutas = 'GESTIONAR_RUTAS';
    case GestionarUsuarios = 'GESTIONAR_USUARIOS';

    public function nombre(): string
    {
        return match ($this) {
            self::VerViajes => 'Ver órdenes de viaje',
            self::ProgramarViajes => 'Crear y programar órdenes',
            self::EmitirGre => 'Emitir guías de remisión',
            self::AnularGre => 'Anular guías de remisión',
            self::RegistrarGasto => 'Registrar gastos',
            self::AprobarGasto => 'Aprobar gastos',
            self::CerrarLiquidacion => 'Cerrar liquidaciones',
            self::ReabrirLiquidacion => 'Reabrir liquidaciones',
            self::EmitirFactura => 'Emitir facturas',
            self::VerTarifas => 'Ver tarifas y cotizar',
            self::CambiarTarifa => 'Crear o cambiar tarifas',
            self::CambiarCosteo => 'Cambiar parámetros de costeo',
            self::VerMargenes => 'Ver márgenes y rentabilidad',
            self::OrdenesTaller => 'Órdenes de taller',
            self::AlmacenRepuestos => 'Almacén de repuestos',
            self::Tesoreria => 'Tesorería y bancos',
            self::GestionarClientes => 'Ver y gestionar clientes',
            self::VerUnidades => 'Ver unidades y remolques',
            self::GestionarUnidades => 'Registrar y editar unidades',
            self::GestionarConductores => 'Ver y gestionar conductores',
            self::VerRutas => 'Ver rutas',
            self::GestionarRutas => 'Registrar y editar rutas',
            self::GestionarUsuarios => 'Gestionar usuarios',
        };
    }

    /** Se audita siempre y se avisa a los administradores. */
    public function esCritico(): bool
    {
        return in_array($this, [self::ReabrirLiquidacion, self::CambiarTarifa, self::CambiarCosteo, self::GestionarUsuarios], true);
    }

    public function alcance(RolBase $rol): Alcance
    {
        if ($rol === RolBase::Administrador) {
            return Alcance::Si;
        }

        // Operaciones, Contabilidad, Taller, Conductor, Cliente.
        [$si, $no] = [Alcance::Si, Alcance::No];
        $fila = match ($this) {
            self::VerViajes => [$si, $si, $no, Alcance::Propio, Alcance::Propio],
            self::ProgramarViajes, self::GestionarUnidades, self::GestionarConductores, self::GestionarRutas, self::VerTarifas => [$si, $no, $no, $no, $no],
            self::EmitirGre, self::AnularGre, self::AprobarGasto, self::CerrarLiquidacion, self::GestionarClientes, self::VerRutas => [$si, $si, $no, $no, $no],
            self::RegistrarGasto => [$si, $si, $no, Alcance::PorValidar, $no],
            self::EmitirFactura, self::Tesoreria => [$no, $si, $no, $no, $no],
            self::VerUnidades => [$si, $no, $si, $no, $no],
            self::VerMargenes => [Alcance::Configurable, $si, $no, $no, $no],
            self::OrdenesTaller, self::AlmacenRepuestos => [$no, $no, $si, $no, $no],
            self::ReabrirLiquidacion, self::CambiarTarifa, self::CambiarCosteo, self::GestionarUsuarios => [$no, $no, $no, $no, $no],
        };

        return $fila[array_search($rol, RolBase::cases(), true) - 1];
    }

    /**
     * Permisos que resultan de un rol, lo que decidió la empresa y las excepciones de la persona.
     *
     * @param  array<string, bool>  $empresa  permiso => permitido, para los configurables de ese rol
     * @param  array<string, bool>  $excepciones  permiso => permitido
     * @return list<string>
     */
    public static function resultantes(RolBase $rol, array $empresa = [], array $excepciones = []): array
    {
        $tiene = function (self $p) use ($rol, $empresa, $excepciones): bool {
            $alcance = $p->alcance($rol);
            $base = $alcance === Alcance::Configurable ? ($empresa[$p->value] ?? false) : $alcance !== Alcance::No;

            // El administrador siempre tiene todo: así la empresa no se queda sin quien la gestione.
            return $rol === RolBase::Administrador ? true : ($excepciones[$p->value] ?? $base);
        };

        return array_values(array_map(fn (self $p) => $p->value, array_filter(self::cases(), $tiene)));
    }
}
