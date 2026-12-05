<?php

/** @var \Framework\Support\LinkGenerator $link */
?>

<div class="container-fluid">
    <div class="row">
        <div class="col mt-5">
            <div class="text-center">
                <h2>Vaííčko MVC FW</h2>
                <h3>Verzia <?= Framework\Core\App::VERSION ?></h3>
                <img src="<?= $link->asset('images/vaiicko_logo.png') ?>" alt="Logo frameworku">
                <p>
                    Gratulujeme, úspešne ste nainštalovali a spustili framework
                    <strong>Vaííčko</strong> <?= Framework\Core\App::VERSION ?>!<br>
                    Veríme, že s ním vytvoríte skvelú aplikáciu.<br>
                </p>
                <p>
                    Tento jednoduchý framework vznikol na výučbu a na lepšie pochopenie architektúry MVC.<br>
                    Je určený študentom predmetu <em>Vývoj aplikácií pre intranet a internet</em>, ale nielen im.
                </p>
            </div>
        </div>
    </div>
    <div class="row mt-3">
        <div class="col text-center">
            <h4>Autori</h4>
            <div>
                <a href="mailto:Patrik.Hrkut@fri.uniza.sk">doc. Ing. Patrik Hrkút, PhD.</a><br>
                <a href="mailto:Michal.Duracik@fri.uniza.sk">Ing. Michal Ďuračík, PhD.</a><br>
                <a href="mailto:Matej.Mesko@fri.uniza.sk">Ing. Matej Meško, PhD.</a><br><br>
                &copy; 2020-<?= e(date('Y')) ?> Žilinská univerzita v Žiline, Fakulta riadenia a informatiky,
                Katedra softvérových technológií
            </div>
        </div>
    </div>
</div>
