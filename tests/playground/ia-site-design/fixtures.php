<?php
/**
 * Los negocios de ejemplo del ensayo de diseño (datos reales de muestra, sin nada inventado que el sitio deba publicar):
 * tres giros distintos y un segundo consultorio del mismo giro que el primero (dos negocios del mismo giro no deben
 * salir iguales).
 */
function digi_sd_fixtures() {
	$week = array( 'state' => 'open', 'from' => '09:00', 'to' => '19:00' );
	return array(
		'salud'       => array(
			'short' => 'CLINICA', 'initials' => 'SF', 'logo' => array( '#0F7C8C', '#12355B' ), 'tones' => array( '#0F7C8C', '#12355B', '#5FA8A0', '#2D4F6C' ), 'photos' => 6,
			'profile' => array( 'name' => 'Clínica Santa Fe', 'giro' => 'salud', 'tone' => 'profesional', 'city' => 'Torreón', 'region' => 'Coahuila', 'address' => 'Av. Morelos 820, Centro', 'postal' => '27000', 'phone' => '8711234567', 'whatsapp' => '8717654321', 'email' => 'citas@clinicasantafe.mx', 'hours' => array( 'mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week, 'sat' => array( 'state' => 'open', 'from' => '09:00', 'to' => '14:00' ), 'sun' => array( 'state' => 'closed' ) ), 'social' => array( 'facebook' => 'https://facebook.com/clinicasantafe' ), 'about' => 'Atención médica familiar en el centro de Torreón: consulta general, control de peso y chequeos preventivos con cita.', 'offers' => array( 'Consulta general', 'Control de peso', 'Chequeo preventivo', 'Atención a domicilio' ) ),
		),
		'restaurante' => array(
			'short' => 'COCINA', 'initials' => 'DL', 'logo' => array( '#C0392B', '#F39C12' ), 'tones' => array( '#C0392B', '#F39C12', '#7B2D26', '#E67E22' ), 'photos' => 7,
			'profile' => array( 'name' => 'La Cocina de Doña Lupe', 'giro' => 'restaurante', 'tone' => 'cercano', 'city' => 'Saltillo', 'region' => 'Coahuila', 'address' => 'Calle Victoria 214, Zona Centro', 'postal' => '25000', 'phone' => '8449876543', 'whatsapp' => '8441112233', 'email' => 'hola@donalupe.mx', 'hours' => array( 'tue' => array( 'state' => 'open', 'from' => '08:00', 'to' => '17:00' ), 'wed' => array( 'state' => 'open', 'from' => '08:00', 'to' => '17:00' ), 'thu' => array( 'state' => 'open', 'from' => '08:00', 'to' => '17:00' ), 'fri' => array( 'state' => 'open', 'from' => '08:00', 'to' => '17:00' ), 'sat' => array( 'state' => 'open', 'from' => '08:00', 'to' => '17:00' ), 'sun' => array( 'state' => 'open', 'from' => '08:00', 'to' => '15:00' ), 'mon' => array( 'state' => 'closed' ) ), 'social' => array( 'instagram' => 'https://instagram.com/donalupe', 'facebook' => 'https://facebook.com/donalupe' ), 'about' => 'Cocina casera de Saltillo: desayunos, comida corrida y guisos del día, en el local o a domicilio.', 'offers' => array( 'Desayunos', 'Comida corrida', 'Servicio a domicilio', 'Eventos y reservaciones' ) ),
		),
		'abogado'     => array(
			'short' => 'DESPACHO', 'initials' => 'OA', 'logo' => array( '#B08D57', '#1C1C1C' ), 'tones' => array( '#3B3B3B', '#B08D57', '#1C1C1C', '#7A6A55' ), 'photos' => 4,
			'profile' => array( 'name' => 'Ortega Abogados', 'giro' => 'abogado', 'tone' => 'elegante', 'city' => 'Monterrey', 'region' => 'Nuevo León', 'address' => 'Av. Constitución 1500, piso 4', 'postal' => '64000', 'phone' => '8183334455', 'whatsapp' => '', 'email' => 'contacto@ortegaabogados.mx', 'hours' => array( 'mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week ), 'social' => array( 'linkedin' => 'https://linkedin.com/company/ortega-abogados' ), 'about' => 'Despacho en Monterrey que acompaña a familias y empresas en asuntos familiares, laborales y trámites legales.', 'offers' => array( 'Asesoría legal', 'Derecho familiar', 'Derecho laboral', 'Trámites' ) ),
		),
		'salud2'      => array(
			'short' => 'MEDINA', 'initials' => 'DM', 'logo' => array( '#6A4C93', '#E56399' ), 'tones' => array( '#6A4C93', '#E56399', '#3D2C5A', '#B5838D' ), 'photos' => 5,
			'profile' => array( 'name' => 'Consultorio Dra. Medina', 'giro' => 'salud', 'tone' => 'profesional', 'city' => 'Gómez Palacio', 'region' => 'Durango', 'address' => 'Blvd. Miguel Alemán 300', 'postal' => '35000', 'phone' => '8712223344', 'whatsapp' => '8715556677', 'email' => 'citas@dramedina.mx', 'hours' => array( 'mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week ), 'social' => array(), 'about' => 'Consulta de medicina general y control de peso con cita, en Gómez Palacio.', 'offers' => array( 'Consulta general', 'Control de peso', 'Certificados médicos' ) ),
		),
		'personal'    => array(
			'short' => 'LAURA', 'initials' => 'LF', 'logo' => array( '#2A9D8F', '#264653' ), 'tones' => array( '#2A9D8F', '#E9C46A', '#264653', '#F4A261' ), 'photos' => 4, 'portrait' => true,
			'profile' => array( 'name' => 'Laura Fe', 'clase' => 'personal', 'giro' => 'independiente', 'tone' => 'cercano', 'city' => 'Torreón', 'region' => 'Coahuila', 'address' => '', 'phone' => '', 'whatsapp' => '8719990011', 'email' => 'hola@laurafe.mx', 'hours' => array(), 'social' => array( 'instagram' => 'https://instagram.com/laurafe' ), 'about' => 'Acompaño a dueñas y dueños de negocio a ordenar sus finanzas y su tiempo, en sesiones en línea o en Torreón.', 'offers' => array( 'Consultoría', 'Sesiones en línea', 'Talleres para equipos' ), 'achievements' => "Talleres para cámaras de comercio de la Laguna\nColumna mensual en una revista local" ),
		),
		'entidad'     => array(
			'short' => 'VILLA', 'initials' => 'VS', 'logo' => array( '#1D3557', '#457B9D' ), 'tones' => array( '#1D3557', '#457B9D', '#A8DADC', '#2B2D42' ), 'photos' => 3,
			'profile' => array( 'name' => 'Municipio de Villa Serena', 'clase' => 'institucion', 'giro' => 'entidad', 'tone' => 'profesional', 'city' => 'Villa Serena', 'region' => 'Coahuila', 'address' => 'Plaza Principal 1, Centro', 'postal' => '27900', 'phone' => '8711000000', 'whatsapp' => '', 'email' => 'atencion@villaserena.gob.mx', 'hours' => array( 'mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week ), 'social' => array( 'facebook' => 'https://facebook.com/villaserena' ), 'about' => 'Gobierno municipal de Villa Serena: trámites, servicios y atención ciudadana.', 'offers' => array( 'Pago de predial', 'Licencias de funcionamiento', 'Constancias', 'Atención ciudadana' ) ),
		),
		'esencial'    => array(
			'short' => 'TAQUERIA', 'initials' => 'TP', 'logo' => array( '#B23A48', '#F2C14E' ), 'tones' => array( '#B23A48', '#F2C14E', '#5C1A1B', '#E07A5F' ), 'photos' => 8,
			'profile' => array( 'name' => 'Taquería El Patrón', 'giro' => 'restaurante', 'tone' => 'alegre', 'nivel' => 'esencial', 'city' => 'Torreón', 'region' => 'Coahuila', 'address' => 'Av. Juárez 900, Centro', 'postal' => '27000', 'phone' => '8714445566', 'whatsapp' => '8714445566', 'email' => 'pedidos@elpatron.mx', 'hours' => array( 'mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week, 'sat' => $week ), 'social' => array( 'facebook' => 'https://facebook.com/elpatron' ), 'about' => 'Tacos de trompo y de guisado en el centro de Torreón, para comer aquí o llevar.', 'offers' => array( 'Tacos de trompo', 'Gringas', 'Órdenes para llevar', 'Eventos' ) ),
		),
		// Marca de dos colores cuyo principal (naranja) no llega a 3:1 sobre blanco: antes no salía en ningún botón ni fondo.
		'naranja'     => array(
			'short' => 'HOGAR', 'initials' => 'SR', 'accent' => '#F97316', 'logo' => array( '#F97316', '#1E3A8A' ), 'tones' => array( '#F97316', '#1E3A8A', '#FDBA74', '#334155' ), 'photos' => 6,
			'profile' => array( 'name' => 'Servicios Rivera', 'giro' => 'hogar', 'tone' => 'cercano', 'city' => 'Torreón', 'region' => 'Coahuila', 'address' => 'Calle Falcón 410, Centro', 'postal' => '27000', 'phone' => '8715550101', 'whatsapp' => '8715550102', 'email' => 'hola@ejemplo.test', 'hours' => array( 'mon' => $week, 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week ), 'social' => array( 'facebook' => 'https://facebook.com/ejemplo' ), 'about' => 'Plomería, electricidad y mantenimiento para casas y negocios de Torreón.', 'offers' => array( 'Reparación de fugas', 'Instalaciones eléctricas', 'Mantenimiento', 'Servicio de urgencia' ) ),
		),
		// Colores elegidos a mano: vino de principal y un dorado claro para los botones.
		'dorado'      => array(
			'short' => 'SALON', 'initials' => 'AV', 'logo' => array( '#5B2245', '#E8B04B' ), 'tones' => array( '#5B2245', '#E8B04B', '#C98BA6', '#3A1A2E' ), 'photos' => 5,
			'profile' => array( 'name' => 'Salón Aurora', 'giro' => 'belleza', 'tone' => 'elegante', 'city' => 'Saltillo', 'region' => 'Coahuila', 'address' => 'Blvd. Colosio 55', 'postal' => '25200', 'phone' => '8445550103', 'whatsapp' => '8445550104', 'email' => 'citas@ejemplo.test', 'hours' => array( 'tue' => $week, 'wed' => $week, 'thu' => $week, 'fri' => $week, 'sat' => $week ), 'social' => array( 'instagram' => 'https://instagram.com/ejemplo' ), 'about' => 'Corte, color y maquillaje con cita en Saltillo.', 'offers' => array( 'Corte y peinado', 'Color', 'Uñas', 'Maquillaje' ), 'colors' => array( 'primary' => '#5B2245', 'secondary' => '#3A1A2E', 'accent' => '#E8B04B', 'text' => '#2B1D26' ) ),
		),
		'sologos'     => array(
			'short' => 'LOGO', 'initials' => 'DB', 'logo' => array( '#111111', '#C9A227' ), 'tones' => array( '#111111' ), 'photos' => 0, 'logos_as_photos' => true,
			'profile' => array( 'name' => 'Despacho Butanda', 'giro' => 'agencia', 'tone' => 'profesional', 'city' => 'Torreón', 'region' => 'Coahuila', 'address' => 'Blvd. Independencia 1300', 'phone' => '8712223333', 'whatsapp' => '8712223333', 'email' => 'hola@despacho.mx', 'hours' => array(), 'social' => array(), 'about' => 'Asesoría digital para negocios de la Laguna.', 'offers' => array( 'Asesoría', 'Diseño', 'Marketing' ) ),
		),
	);
}
