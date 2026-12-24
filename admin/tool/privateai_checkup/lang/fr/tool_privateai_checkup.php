<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * French language strings for tool_privateai_checkup.
 *
 * @package    tool_privateai_checkup
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about:afterend'] = 'Cela peut être voulu, par exemple pour un rattrapage.';
$string['about:beforestart'] = 'Ces dates viennent souvent d\'un ancien cours.';
$string['about:closesfirst'] = 'Les étudiants ne peuvent jamais participer à ces activités.';
$string['about:contradiction'] = 'Les étudiants risquent de ne pas savoir laquelle est vraie.';
$string['about:courseends'] = 'L\'une des deux dates des paramètres du cours est fausse.';
$string['about:deadlink'] = 'Les étudiants obtiennent une erreur, ou l\'adresse appartient peut-être maintenant à quelqu\'un d\'autre.';
$string['about:emptysection'] = 'Les étudiants voient le titre et rien d\'autre. Cachez ces sections tant qu\'elles sont vides.';
$string['about:headingjump'] = 'Les personnes qui écoutent une page passent de titre en titre. Quand un niveau manque, elles pensent avoir manqué quelque chose.';
$string['about:lostlink'] = 'Ces liens mènent à un élément de ce site qui n\'existe plus.';
$string['about:missingfile'] = 'Le texte affiche ou lie un fichier qui n\'est pas là. Les étudiants voient un vide ou une erreur.';
$string['about:noalt'] = 'Les étudiants qui ne peuvent pas voir ces images n\'entendent rien, ou seulement un nom de fichier. Rédigez une description, ou demandez à l\'IA d\'en proposer une.';
$string['about:nofile'] = 'Les étudiants voient une erreur quand ils les ouvrent.';
$string['about:noheader'] = 'Dans un tableau avec des cellules d\'en-tête, un lecteur d\'écran annonce la colonne de chaque valeur. Définissez-les dans les propriétés du tableau, dans l\'éditeur.';
$string['about:othercourse'] = 'Après la copie d\'un cours, des liens mènent souvent encore à l\'ancien. Les étudiants risquent de ne pas pouvoir l\'ouvrir.';
$string['about:vaguelink'] = 'Une personne qui écoute une liste de liens n\'entend que ces mots. Indiquez dans le lien où il mène.';
$string['alt'] = 'Décrire une image';
$string['alt:about'] = 'Un lecteur d\'écran lit la description aux étudiants qui ne voient pas l\'image. Elle s\'affiche aussi quand l\'image ne se charge pas.';
$string['alt:around'] = 'Le texte autour :';
$string['alt:back'] = 'Retour au bilan';
$string['alt:changed'] = 'Quelqu\'un a modifié ce texte entre-temps. Vérifiez de nouveau le cours.';
$string['alt:decoration'] = 'Cette image est purement décorative, et il ne manque rien sans elle';
$string['alt:done'] = 'Enregistrée dans le texte du cours.';
$string['alt:empty'] = 'Rédigez une description, ou cochez que l\'image est purement décorative.';
$string['alt:gone'] = 'Cette image a maintenant une description, ou elle n\'est plus là. Vérifiez de nouveau le cours.';
$string['alt:isdecoration'] = 'Marquée comme décorative.';
$string['alt:noanswer'] = 'Le modèle n\'a pas décrit l\'image. Réessayez, ou rédigez la description vous-même.';
$string['alt:nopreview'] = 'Cette image se trouve sur un autre site web ou est trop grande pour être affichée ici.';
$string['alt:off'] = 'Les propositions par IA sont désactivées ici. Vous pouvez rédiger la description vous-même.';
$string['alt:picture'] = 'L\'image {$a}, que vous allez décrire';
$string['alt:save'] = 'Enregistrer';
$string['alt:saved'] = 'Description actuelle : {$a}';
$string['alt:suggest'] = 'Proposer avec l\'IA';
$string['alt:text'] = 'Description';
$string['alt:tip'] = 'Une ou deux phrases qui disent à quoi sert l\'image. Pour un graphique, indiquez son message et les valeurs les plus importantes.';
$string['alt:undo'] = 'Annuler';
$string['alt:undone'] = 'La description a été retirée.';
$string['alt:unreadable'] = 'L\'IA ne peut pas lire ce type d\'image.';
$string['alt:wait'] = 'Cela peut prendre une minute. L\'image est envoyée au serveur d\'IA de ce site.';
$string['alt:warning'] = 'L\'IA peut mal lire des chiffres et des légendes et passer à côté de l\'essentiel. Comparez ce texte avec l\'image avant de l\'enregistrer.';
$string['cachedef_links'] = 'Résultats des vérifications de liens';
$string['checklinks'] = 'Vérifier les liens vers d\'autres sites web';
$string['checklinks_desc'] = 'Ce site ouvre les pages web publiques vers lesquelles les enseignants font des liens et regarde si elles existent encore. Les autres sites web voient l\'adresse de ce serveur, et rien sur les enseignants ou les cours. Chaque bilan interroge un même site web au maximum 30 fois, et 300 fois au total, et un résultat reste valable un jour. Les adresses de votre propre réseau ne sont jamais ouvertes.';
$string['checkup'] = 'Bilan du cours';
$string['client:about'] = 'Trouve sans IA les anciennes dates, les liens morts et les fichiers manquants d\'un cours. Avec l\'IA, il signale des règles qui se contredisent et propose des descriptions d\'images.';
$string['dismiss'] = 'Écarter';
$string['dismissed'] = 'Écarté. Il ne réapparaîtra que si quelque chose change à son sujet.';
$string['dismissedlist'] = 'Écartés : {$a}';
$string['dismissname'] = 'Écarter : {$a}';
$string['error:running'] = 'Un bilan de ce cours est encore en cours.';
$string['event:checkup_run'] = 'Cours vérifié';
$string['event:finding_dismissed'] = 'Problème écarté';
$string['event:finding_restored'] = 'Problème écarté de nouveau affiché';
$string['fix'] = 'Corriger';
$string['fixname'] = 'Corriger : {$a}';
$string['found:afterend'] = 'Prévu le {$a->date}, mais le cours se termine le {$a->end}.';
$string['found:beforestart'] = 'Se termine le {$a->date}, mais le cours commence le {$a->start}.';
$string['found:closesfirst'] = 'Ouvre le {$a->opens}, ferme le {$a->closes}.';
$string['found:courseends'] = 'Commence le {$a->start}, se termine le {$a->end}.';
$string['found:deadlinkgone'] = '{$a->url} : le site web indique que cette page n\'existe pas.';
$string['found:deadlinknohost'] = '{$a->url} : ce serveur ne trouve aucun site web portant ce nom. Essayez le lien vous-même, car un filtre de votre réseau peut en être la cause.';
$string['found:emptysection'] = 'Aucun texte, et aucune activité visible par les étudiants.';
$string['found:headingjump'] = '« {$a->heading} » est un titre de niveau {$a->to}, mais le précédent est de niveau {$a->from}.';
$string['found:lostlink'] = '{$a->url}';
$string['found:missingfile'] = 'Fichier manquant : {$a->file}';
$string['found:noalt'] = 'Image : {$a->file}';
$string['found:nofile'] = 'Aucun fichier n\'a été déposé.';
$string['found:noheader'] = 'Le tableau commence par « {$a->begin} »';
$string['found:othercourse'] = '{$a->url}';
$string['found:vaguelink'] = '« {$a->link} » mène à {$a->url}';
$string['hints:about'] = 'Par exemple deux dates pour une même échéance. Les textes et documents du cours sont envoyés aux serveurs d\'IA de ce site. Cela prend quelques minutes.';
$string['hints:ask'] = 'Demander aussi à l\'IA de chercher des règles qui se contredisent';
$string['hints:cut'] = 'Contradictions : l\'IA a comparé une partie des textes et des paramètres. Ce cours en contient davantage.';
$string['hints:done'] = 'Contradictions : l\'IA a comparé les textes et les paramètres.';
$string['hints:failed'] = 'Contradictions : la recherche a échoué. Réessayez plus tard, ou demandez à votre administrateur.';
$string['hints:none'] = 'Contradictions : non recherchées cette fois.';
$string['hints:off'] = 'La recherche de contradictions avec l\'IA est désactivée ici. Toutes les autres vérifications fonctionnent.';
$string['hints:setup'] = 'Configurer';
$string['hints:waiting'] = 'Contradictions : l\'IA compare encore. Cela prend généralement quelques minutes.';
$string['hints:warning'] = 'Les signalements de l\'IA sont souvent faux, et certaines contradictions ne sont pas trouvées. Lisez les deux passages avant de modifier quoi que ce soit.';
$string['intro'] = 'Cherche les anciennes dates, les liens morts, les fichiers manquants, les sections vides et les textes difficiles à utiliser avec un lecteur d\'écran. Rien n\'est modifié dans votre cours. Vous décidez ce qu\'il faut corriger.';
$string['links:done'] = 'Liens vers d\'autres sites web : {$a->checked} vérifiés, {$a->unknown} sans réponse claire. Ouvrez ceux-là vous-même.';
$string['links:failed'] = 'Liens vers d\'autres sites web : la vérification ne s\'est pas terminée. Réessayez plus tard, ou demandez à votre administrateur.';
$string['links:off'] = 'Liens vers d\'autres sites web : non vérifiés. L\'administrateur a désactivé cette vérification.';
$string['links:waiting'] = 'Liens vers d\'autres sites web : vérification en cours. Cela prend généralement quelques minutes.';
$string['nothing'] = 'Rien trouvé. Cela ne veut pas dire que tout est juste.';
$string['place:course'] = 'Paramètres du cours';
$string['pluginname'] = 'Private AI bilan du cours';
$string['privacy:finding'] = 'Ce qui a été trouvé dans les cours';
$string['privacy:finding:dismissedby'] = 'Qui a écarté le problème';
$string['privacy:finding:timedismissed'] = 'Quand il a été écarté';
$string['privacy:run'] = 'Le dernier bilan de chaque cours';
$string['privacy:run:timestarted'] = 'Quand il a été lancé';
$string['privacy:run:userid'] = 'Qui l\'a lancé';
$string['privateai_checkup:check'] = 'Chercher des erreurs dans un cours';
$string['reload'] = 'Actualiser';
$string['restore'] = 'Afficher de nouveau';
$string['restored'] = 'Le problème est de nouveau dans la liste.';
$string['restorename'] = 'Afficher de nouveau : {$a}';
$string['results'] = 'Dernière vérification : {$a}';
$string['setting:attempts'] = 'Paramètre : tentatives autorisées : {$a}';
$string['setting:deadline'] = 'Paramètre : ferme ou est à rendre le {$a}';
$string['setting:points'] = 'Paramètre : nombre maximal de points : {$a}';
$string['setting:timelimit'] = 'Paramètre : temps limite : {$a}';
$string['start'] = 'Vérifier maintenant';
$string['task:contradictions'] = 'Chercher des contradictions dans un cours';
$string['task:links'] = 'Vérifier les liens vers d\'autres sites web';
$string['type:afterend'] = 'Après la fin du cours';
$string['type:beforestart'] = 'Se termine avant le début du cours';
$string['type:closesfirst'] = 'Ferme avant d\'ouvrir';
$string['type:contradiction'] = 'Règles qui se contredisent peut-être';
$string['type:courseends'] = 'Le cours se termine avant de commencer';
$string['type:deadlink'] = 'Liens morts';
$string['type:emptysection'] = 'Sections vides';
$string['type:headingjump'] = 'Titres qui sautent un niveau';
$string['type:lostlink'] = 'Liens vers des activités ou des cours supprimés';
$string['type:missingfile'] = 'Images et fichiers manquants';
$string['type:noalt'] = 'Images sans description';
$string['type:nofile'] = 'Activités « Fichier » sans fichier';
$string['type:noheader'] = 'Tableaux sans cellules d\'en-tête';
$string['type:othercourse'] = 'Liens vers un autre cours';
$string['type:vaguelink'] = 'Liens qui ne disent pas où ils mènent';
