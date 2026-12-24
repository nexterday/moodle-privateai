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
 * French texts.
 *
 * @package    tool_privateai_gateway
 * @copyright  2026 Nexterday {@link https://github.com/Nexterday}
 * @author     Nexterday
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['about'] = 'D\'autres programmes de votre établissement, par exemple une recherche de bibliothèque ou un script de recherche, peuvent utiliser le serveur IA de ce site. Ils parlent l\'interface d\'OpenAI, reçoivent chacun une clé et restent dans les limites que vous fixez. Le filtre de confidentialité, la pause de l\'IA et le rapport d\'utilisation de Private AI s\'appliquent aussi à eux. Ici, le filtre ne reconnaît pas les noms de personnes, seulement les adresses e-mail, les numéros de téléphone et les formats d\'identifiants que vous avez définis.';
$string['client:about'] = 'Permet à d\'autres programmes de l\'établissement d\'utiliser le serveur IA, avec des clés et des limites par jour.';
$string['close'] = 'Désactiver la passerelle';
$string['closed'] = 'La passerelle est désactivée. Aucune clé ne fonctionne maintenant.';
$string['confirm:delete'] = 'Supprimer la clé de « {$a} » et ses chiffres ? Le programme ne reçoit plus de réponse. Cette action est irréversible.';
$string['confirm:renew'] = 'Remplacer la clé de « {$a} » ? L\'ancienne clé cesse de fonctionner tout de suite, et le programme a besoin de la nouvelle.';
$string['connect'] = 'Ce qu\'il faut à un programme';
$string['connect:about'] = 'Les programmes nomment ces modèles, et Private AI décide quel modèle répond. Vous pouvez le changer sur la page Plugins sans rien changer dans les programmes. Les images, le son et les fichiers ne sont pas acceptés.';
$string['connect:address'] = 'Adresse';
$string['connect:chat'] = 'Modèle pour les textes';
$string['connect:embed'] = 'Modèle pour les vecteurs';
$string['delete'] = 'Supprimer';
$string['deleted'] = '« {$a} » a été supprimée.';
$string['error:addresses'] = 'Ce n\'est ni une adresse ni une plage : {$a}';
$string['error:nothing'] = 'Autorisez les textes, les vecteurs ou les deux.';
$string['error:number'] = 'Saisissez un nombre entre 0 et 2 000 000 000.';
$string['event:key_changed'] = 'Clé de la passerelle modifiée';
$string['key:add'] = 'Ajouter une clé';
$string['key:addresses'] = 'Adresses autorisées';
$string['key:addresses_help'] = 'Adresses ou plages des ordinateurs qui peuvent utiliser cette clé, une par ligne, par exemple 10.1.2.3 ou 10.1.0.0/16. Vide autorise toutes les adresses. Si ce champ est rempli, une clé perdue ne sert à rien ailleurs.';
$string['key:dailyrequests'] = 'Requêtes par jour';
$string['key:dailyrequests_help'] = 'Après ce nombre, le programme doit attendre minuit, dans le fuseau horaire du serveur. 0 signifie sans limite.';
$string['key:dailytokens'] = 'Tokens par jour';
$string['key:dailytokens_help'] = 'Un token correspond à environ trois quarts d\'un mot anglais. Les questions et les réponses comptent. Le nombre n\'est connu qu\'après une réponse, donc les dernières requêtes d\'un jour peuvent le dépasser un peu. 0 signifie sans limite.';
$string['key:edit'] = 'Modifier la clé';
$string['key:enabled'] = 'Active';
$string['key:limits'] = 'Limites';
$string['key:maychat'] = 'Peut demander des textes';
$string['key:mayembed'] = 'Peut demander des vecteurs';
$string['key:mayembed_help'] = 'Les vecteurs transforment un texte en nombres, pour qu\'un programme puisse chercher par le sens.';
$string['key:name'] = 'Programme';
$string['key:name_help'] = 'Nommez le programme et la personne responsable, par exemple « Recherche de bibliothèque, accueil ». N\'utilisez pas le nom d\'un étudiant.';
$string['key:parallel'] = 'Requêtes en même temps';
$string['key:parallel_help'] = 'Chaque requête en attente occupe un processus de ce serveur web, qui manque alors aux personnes qui utilisent Moodle. Choisissez un petit nombre.';
$string['key:restsinexams'] = 'Au repos pendant un verrouillage d\'examen';
$string['key:restsinexams_help'] = 'Pendant un verrouillage d\'examen, les programmes avec cette clé ne reçoivent pas de réponse. Si vous désactivez cela, des étudiants pourraient atteindre le modèle par ce programme pendant un examen.';
$string['key:safety'] = 'Sécurité';
$string['key:state'] = 'État';
$string['key:timeexpires'] = 'Valable jusqu\'au';
$string['keys'] = 'Clés';
$string['keys:anywhere'] = 'fonctionne depuis toutes les adresses';
$string['keys:inexams'] = 'fonctionne aussi pendant un verrouillage d\'examen';
$string['keys:month'] = 'Requêtes en 30 jours';
$string['keys:none'] = 'Il n\'y a pas encore de clé. Créez-en une par programme, pour pouvoir voir et arrêter chacun séparément.';
$string['keys:refused'] = 'Refusées en 30 jours';
$string['keys:today'] = 'Requêtes aujourd\'hui';
$string['keys:tokens'] = 'Tokens en 30 jours';
$string['keys:until'] = 'jusqu\'au {$a}';
$string['newkey'] = 'Copiez la nouvelle clé maintenant';
$string['newkey:about'] = 'Elle n\'est affichée qu\'une fois et ne peut plus être lue ensuite, car ce site n\'en garde pas de copie. Envoyez-la par un moyen sûr, pas par courriel.';
$string['newkey:label'] = 'Nouvelle clé';
$string['open'] = 'Activer la passerelle';
$string['opened'] = 'La passerelle est activée.';
$string['pluginname'] = 'Passerelle du campus';
$string['privacy:key'] = 'Clés de programmes. Aucune requête n\'est liée à une personne, et aucun texte d\'une requête n\'est enregistré.';
$string['privacy:key:name'] = 'Nom du programme, qui peut contenir le nom d\'une personne responsable';
$string['privacy:key:timemodified'] = 'Quand la clé a été modifiée en dernier';
$string['privacy:key:usermodified'] = 'Qui a modifié la clé en dernier';
$string['privacy:local_privateai'] = 'Les requêtes passent par le hub de Private AI vers le serveur IA, sans personne.';
$string['privateai_gateway:manage'] = 'Gérer la passerelle du campus et ses clés';
$string['renew'] = 'Remplacer';
$string['state:closed'] = 'La passerelle est désactivée';
$string['state:expired'] = 'Expirée';
$string['state:off'] = 'Désactivée';
$string['state:on'] = 'Active';
$string['state:open'] = 'La passerelle est activée';
$string['task:cleanup'] = 'Supprimer les anciens chiffres de la passerelle du campus';
$string['warning:insecure'] = 'Ce site n\'utilise pas HTTPS. Les clés et les textes circuleraient sans protection et d\'autres pourraient les lire. Mettez en place HTTPS avant de donner une clé.';
$string['warning:open'] = 'Toute personne qui a une clé peut tout demander au modèle, depuis chaque adresse autorisée pour la clé. Ce site voit le programme et jamais la personne : les limites par personne, les réglages des cours et le verrou pendant un test ne s\'appliquent pas. Donnez des clés à des programmes qui ont une personne responsable, jamais à des étudiants.';
