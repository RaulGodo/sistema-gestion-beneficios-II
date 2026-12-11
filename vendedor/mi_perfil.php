<?php
session_start();

if (
    !isset($_SESSION["dnivendedor"]) ||
    $_SESSION["rol"] != "vendedor"
) {
    header("Location: ../formlogin.php");
    exit();
}

$rolPerfil = "vendedor";
$claveDni = "dnivendedor";
$urlVolver = "inicio_vendedor.php";

require("../perfil_comun.php");
