@extends('layouts.app')

@section('title', 'Guía · Contactos editoriales')

@section('content')
<div class="app-content">
<div class="container-fluid">
    @include('plugins.editorial-contacts._nav', ['activeTab' => 'guide'])

    <div class="card border-0 shadow-sm"><div class="card-body" style="max-width:900px">

        <h4>Para qué sirve</h4>
        <p>Es la agenda de personas que quieres entrevistar o perfilar en tus medios: de dónde salieron, en qué medio van a salir y en qué punto está cada una. Sirve para no perder a nadie entre chivatos, mensajes de Instagram y propuestas, y para no repetir a la misma persona en dos cabeceras.</p>

        <h4 class="mt-4">Conceptos</h4>
        <ul>
            <li><strong>Editora:</strong> la empresa responsable de los datos, que se toma del <em>nombre legal</em> de cada medio (Ajustes → Legal). Todos los medios con el mismo nombre legal comparten agenda. Un medio sin nombre legal tiene agenda propia.</li>
            <li><strong>Persona:</strong> una ficha por persona y editora (nombre, disciplina, ciudad, país, Instagram, web y notas).</li>
            <li><strong>Candidatura:</strong> la persona en un medio concreto, con formato (entrevista o perfil) y estado. Una persona puede tener candidatura en varios medios, pero el panel avisa: la regla es <em>una entrevista principal en un solo medio</em>.</li>
            <li><strong>Entidad:</strong> escuela, agencia o festival que puede proponer candidatas. Las personas se pueden vincular a su entidad.</li>
        </ul>

        <h4 class="mt-4">Estados</h4>
        <p>Detectada → Preseleccionada → Contactada → Aceptó → Entrevistada → Publicada. También: Descartada y Sin respuesta. Cada cambio queda en el historial de la ficha, con la nota que escribas.</p>

        <h4 class="mt-4">Paso a paso</h4>
        <ol>
            <li><strong>Desde un chivato:</strong> News Aggregator → abre un chivato → «Guardar como candidato». Escribe el nombre de la persona (el chivato es una noticia, el nombre no siempre es el título), elige el medio y guarda. La ficha enlaza al chivato de origen.</li>
            <li><strong>Desde Instagram u otra vía:</strong> en esta pantalla, «Añadir candidato» con su @ y el origen «Instagram».</li>
            <li>Cuando le escribas, pasa la candidatura a <em>Contactada</em> con una nota («mensaje directo desde @cuenta del medio»).</li>
            <li>Al publicar, pon el ID del artículo y el estado <em>Publicada</em>.</li>
        </ol>

        <h4 class="mt-4">Lo que NO hace todavía</h4>
        <ul>
            <li><strong>Etiquetas</strong> (desde la 0.3): cada empresa tiene las suyas. Escríbelas separadas por comas en la ficha o en el alta, por ejemplo «Screen Art Films», «Prensa», «Compositores», y se crean solas. Sirven para marcar submarcas o secciones y para filtrar el listado. Se renombran o borran en la pestaña «Etiquetas».</li>
            <li><strong>Solo contacto</strong>: para alguien que no es candidato a entrevista (prensa, distribución, colaboradores), elige «Solo contacto · Empresa» en el alta. Si más adelante va a un medio, añade la candidatura desde su ficha.</li>
            <li>Los medios marcados como <strong>de cliente</strong> en la lista de tenants no aparecen aquí: sus contactos no son nuestros.</li>
            <li><strong>Correo y teléfono</strong> (desde la 0.2): apunta solo los que la persona nos da para su entrevista, en la tarjeta «Contacto» de su ficha, y escribe cómo nos llegaron (p. ej. «DM de Instagram al aceptar»). Se guardan cifrados, nunca se publican y no van en las notas. El buscador encuentra a la persona si escribes su correo exacto, y avisa si ese correo ya está en otra ficha de la editora.</li>
            <li>Ese contacto solo sirve para hablar de su entrevista o perfil. Para otros medios de la red, premios o comunicaciones comerciales hará falta su permiso por separado, que llegará con el <strong>formulario de aceptación</strong> (fase 2).</li>
            <li>No envía mensajes ni correos.</li>
            <li>No mira los artículos publicados por su cuenta: el ID del artículo lo pones tú.</li>
        </ul>

        <h4 class="mt-4">Mayoría de edad</h4>
        <p>Toda la red trabaja solo con personas mayores de edad. Si no consta, no se pasa de <em>Preseleccionada</em> sin comprobarlo.</p>

        <h4 class="mt-4">Problemas frecuentes</h4>
        <ul>
            <li><em>«Esa persona ya estaba en la agenda: se ha añadido la candidatura a su ficha.»</em> Ya existía alguien con el mismo nombre en esa editora; no se crea otra ficha.</li>
            <li><em>«Ese medio no es de la misma editora.»</em> Solo puedes añadir candidaturas en medios con el mismo nombre legal.</li>
            <li>Un medio aparece como «Medio #N»: le falta el nombre legal en Ajustes → Legal.</li>
        </ul>
    </div></div>
</div>
</div>
@endsection
