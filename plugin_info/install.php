<?php

/* This file is part of Jeedom.
 *
 * Jeedom is free software: you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * Jeedom is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 *
 * You should have received a copy of the GNU General Public License
 * along with Jeedom. If not, see <http://www.gnu.org/licenses/>.
 */

require_once dirname(__FILE__) . '/../../../core/php/core.inc.php';

function baro_install()
{
    // Config CRON
    config::save('functionality::cron5::enable', 0, 'baro');
    config::save('functionality::cron10::enable', 0, 'baro');
    config::save('functionality::cron15::enable', 0, 'baro');
    config::save('functionality::cron30::enable', 1, 'baro');
    config::save('functionality::cronHourly::enable', 0, 'baro');

    $cron = cron::byClassAndFunction('baro', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }

    //message::add('Plugin Tendance Baro', 'Merci pour l\'installation du plugin.');
}

function baro_update()
{
    // Pas de clé API (aucune API plugin exposée) : purge d'une éventuelle clé héritée
    baro_removeApiKey();

    $cron = cron::byClassAndFunction('baro', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }

    if (config::byKey('functionality::cron5::enable', 'baro', -1) == -1) {
        config::save('functionality::cron5::enable', 0, 'baro');
    }

    if (config::byKey('functionality::cron10::enable', 'baro', -1) == -1) {
        config::save('functionality::cron10::enable', 0, 'baro');
    }

    if (config::byKey('functionality::cron15::enable', 'baro', -1) == -1) {
        config::save('functionality::cron15::enable', 0, 'baro');
    }

    if (config::byKey('functionality::cron30::enable', 'baro', -1) == -1) {
        config::save('functionality::cron30::enable', 1, 'baro');
    }

    if (config::byKey('functionality::cronHourly::enable', 'baro', -1) == -1) {
        config::save('functionality::cronHourly::enable', 0, 'baro');
    }

    baro_removeOldFiles();

    $plugin = plugin::byId('baro');
    $eqLogics = eqLogic::byType($plugin->getId());
    log::add('baro', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 1/3 :/fg:───▶︎ ' . (__('Mise en place des nouveautés', __FILE__)));
    foreach ($eqLogics as $eqLogic) {
        //baro_updateLogicalId($eqLogic, 'tendance', 'td');
        //baro_updateLogicalId($eqLogic, 'tendance_num', 'td_num');
        baro_updateLogicalId($eqLogic, 'pressure', null, 2, 'Pression Atmosphérique');
        baro_updateLogicalId($eqLogic, 'dPdT', null, 2);
        // Recopie de la mesure (case "Recopier la donnée du paramètre dans la commande") : conservée pour les équipements qui ont déjà ces commandes, désactivée pour les autres
        if ($eqLogic->getConfiguration('copySourceCmd', '') === '') {
            $copy = 0;
            foreach (array('pressure') as $logicalId) {
                if (is_object($eqLogic->getCmd('info', $logicalId))) {
                    $copy = 1;
                    break;
                }
            }
            $eqLogic->setConfiguration('copySourceCmd', $copy);
            $eqLogic->save(true);
            log::add('baro', 'debug', '│ ───▶︎ ' . $eqLogic->getHumanName() . ' : ' . __('Recopie de la mesure', __FILE__) . ' = ' . $copy);
        }
    }
    log::add('baro', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 2/3 :/fg:───▶︎ ' . (__('Suppression des commandes obsolètes', __FILE__)));

    log::add('baro', 'debug', '│ :fg-warning:' . (__('Étape', __FILE__)) . ' 3/3 :/fg:───▶︎ ' . (__('Sauvegarde des équipements', __FILE__)));
    // Sauvegarde complète (postSave) : nouvelles commandes créées puis valeurs mises à jour pour les équipements actifs
    // Erreur d'un équipement (configuration incomplète) déjà ajoutée au log par le plugin : la mise à jour continue avec les suivants
    baro_removeConstantCalcul();
    foreach (eqLogic::byType('baro') as $eq) {
        try {
            $eq->save();
        } catch (Throwable $e) {
        }
    }

    // Sécurité : si une clé API subsiste malgré la purge, la désactiver et la restreindre
    baro_disableApiKey();
}

// Fonctions préfixées par l'id du plugin : pas de conflit avec les mêmes fonctions d'un autre plugin chargées dans le même processus PHP
function baro_updateLogicalId($eqLogic, $from, $to, $_historizeRound = null, $name = null)
{
    $command = $eqLogic->getCmd(null, $from);
    if (is_object($command)) {
        if ($to != null) {
            $command->setLogicalId($to);
        }
        if ($_historizeRound != null) {
            log::add('baro', 'debug', '[INFO] ' . __('Correction de l\'Arrondi (Nombre de décimale) pour', __FILE__) . ' : ' . $from . ' ->  ' . __('Par la valeur', __FILE__) . ' : ' . $_historizeRound);
            $command->setConfiguration('historizeRound', $_historizeRound);
        }
        if ($name != null) {
            $command->setName($name);
        }
        $command->save(true);
    }
}

// Fichiers des anciennes versions supprimés à la mise à jour (la mise à jour du plugin ne retire pas les fichiers absents de la nouvelle version)
function baro_removeOldFiles()
{
    $oldFiles = array(
        // Fichier de présentation du dépôt GitHub, inutile dans Jeedom
        'README.md',
        // Anciennes icônes de la tendance (remplacées par tendance_N_light.svg et tendance_N_dark.svg)
        'core/template/img/tendance_0.png',
        'core/template/img/tendance_1.png',
        'core/template/img/tendance_2.png',
        'core/template/img/tendance_3.png',
        'core/template/img/tendance_4.png',
        'core/template/img/tendance_5.png',
    );
    $root = dirname(__FILE__) . '/../';
    foreach ($oldFiles as $oldFile) {
        if (!file_exists($root . $oldFile)) {
            continue;
        }
        unlink($root . $oldFile);
        log::add('baro', 'debug', '| :fg-info:───▶︎ ' . __('Suppression du fichier', __FILE__) . ' ::/fg: ' . $oldFile);
    }
}

function baro_remove()
{
    $cron = cron::byClassAndFunction('baro', 'pull');
    if (is_object($cron)) {
        $cron->remove();
    }
    // Suppression Clef API
    baro_removeApiKey();
}

// Correction du 27/12/2026 : formule de calcul réduite à un nombre (ex. "360", reste d'anciennes versions de la création des commandes) : la commande valait toujours ce nombre ; formule supprimée
// Seul un nombre seul est supprimé : une formule de l'utilisateur (avec #value#, une autre commande ou une fonction) est conservée
function baro_removeConstantCalcul()
{
    foreach (eqLogic::byType('baro') as $eqLogic) {
        foreach ($eqLogic->getCmd('info') as $cmd) {
            $calcul = trim((string) $cmd->getConfiguration('calculValueOffset', ''));
            if ($calcul !== '' && is_numeric($calcul)) {
                $cmd->setConfiguration('calculValueOffset', '');
                $cmd->save(true);
                log::add('baro', 'debug', '│ ───▶︎ ' . $eqLogic->getHumanName() . ' : ' . $cmd->getName() . ' : ' . __('formule de calcul incorrecte supprimée', __FILE__) . ' (' . $calcul . ')');
            }
        }
    }
}
// Purge d'une éventuelle clé API héritée (aucune API plugin exposée) : appelée au début de update et dans remove
function baro_removeApiKey()
{
    $pluginId = basename(realpath(__DIR__ . '/..'));
    config::remove('api', $pluginId);
    config::remove("api::{$pluginId}::mode");
    config::remove("api::{$pluginId}::restricted");
}

// Sécurité : si une clé API subsiste malgré la purge, la désactiver et la restreindre
function baro_disableApiKey()
{
    $pluginId = basename(realpath(__DIR__ . '/..'));
    if (config::byKey('api', $pluginId) !== '') {
        config::save("api::{$pluginId}::mode", 'disable');
        config::save("api::{$pluginId}::restricted", 1);
    }
}
