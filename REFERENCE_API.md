# 📚 Référence complète des fonctions et méthodes - Module media_album_light_table_style

**Date**: 30 novembre 2026  
**Module**: media_album_light_table_style  
**Lieu**: `/web/modules/custom/media_album_light_table_style`  

> Ce document rassemble TOUTES les fonctions et méthodes publiques du module, avec leurs paramètres d'entrée, types de retour et descriptions.

---

## 📋 Table des matières

1. [Plugins Views - Style Gallery](#plugins-views--style-gallery)
2. [Traits](#traits)
3. [Services](#services)
4. [Contrôleurs](#contrôleurs)
5. [Formulaires](#formulaires)

---

## Plugins Views - Style Gallery

### MediaAlbumLightTableStyle
📄 Fichier: `src/Plugin/views/style/MediaAlbumLightTableStyle.php`

**Description**: Plugin de style Views pour galerie média en table "légère" avec grid responsive, drag-and-drop, groupage hiérarchique et métadonnées.

**Propriétés de classe:**
- `protected $usesRowPlugin = TRUE` - Utilise le plugin Drupal row
- `protected $usesFields = TRUE` - Utilise les champs Views
- `protected $usesGrouping = TRUE` - Support du groupage hierarchique

| # | Méthode | Paramètres | Retour | Description |
|---|---------|-----------|--------|-------------|
| 1 | `__construct()` | `$configuration` (array), `$plugin_id` (string), `$plugin_definition` (mixed), `$file_url_generator` (FileUrlGeneratorInterface), `$entity_type_manager` (EntityTypeManagerInterface), `$stream_wrapper_manager` (StreamWrapperManagerInterface), `$grouping_config_service` (AlbumGroupingConfigService) | **void** | Constructeur - Initialise plugin style avec services injectés pour gérer URLs, entités, flux et groupement |
| 2 | `create()` | `$container` (ContainerInterface), `$configuration` (array), `$plugin_id` (string), `$plugin_definition` (array) | **MediaAlbumLightTableStyle** | Factory method statique - Crée instance du plugin via conteneur DI |
| 3 | `defineOptions()` | *(aucun)* | **array** | Définit options par défaut du style : image_thumbnail_style, columns, gap, justify, align, responsive, field_groups, show_ungrouped, use_actions, use_save_reorg, use_global_actions, field_mapping, css_selectors |
| 3 | `buildOptionsForm()` | `&$form` (array), `$form_state` (FormStateInterface) | **void** | Crée formulaire configuration du style Views : visu_params (columns, gap, image_thumbnail_style, justify, align, responsive), options (use_actions, use_save_reorg, use_global_actions), field_mapping (thumbnail, name, details, preview), css_selectors |
| 4 | `validateOptionsForm()` | `&$form` (array), `$form_state` (FormStateInterface) | **void** | Validation des options du style |
| 5 | `getGroupedFields()` | *(aucun)* | **array** | Retourne la liste des IDs de champs assignés aux groupes |
| 6 | `render()` | *(aucun)* | **array** | Rendu principal : prépare groups, charge actions, injecte settings JS (dragtool, mediaLightTableActions), attache librairies |
| 7 | `getMediaImageSize()` | `$index` (int), `$field_id` (string), `$image_style` (string|null) | **array** | Retourne [width, height] de l'image media à l'index donné |
| 8 | `getMediaFullInfo()` | `$index` (int) | **array** | Retourne infos complètes media (thumbnail, taille, bundle, custom fields) pour l'index donné |
| 9 | `getMediaRowFullInfo()` | `$row` (ResultRow), `$image_style` (string|null) | **array** | Récupère infos complètes d'un media depuis une row (thumbnail, URL, MIME, dimensions, champs custom) |
| 10 | `getMediaThumbnail()` | `$media` (MediaInterface), `$style_name` (string|null) | **array** | Récupère thumbnail avec style image appliqué (URL, alt, title, width, height) |
| 11 | `getMediaImageSize()` | `$index` (int), `$field_id` (string), `$image_style` (string|null) | **array** | Retourne dimensions de l'image source du media (via getimagesize) |
| 12 | `getMediaFullInfo()` | `$index` (int) | **array** | Récupère infos complètes media pour l'index (délègue à getMediaRowFullInfo) |
| 11 | `getMediaRowFullInfo()` | `$row` (ResultRow), `$image_style` (string|null) | **array** | Extrait infos complètes depuis une row (thumbnail, URL, MIME, dimensions, bundle, custom_fields) |
| 12 | `filterEmptyGroups()` | `$groups` (array) | **array** | Filtre récursif : garde structure pour drag-and-drop, retire albums vides |
| 13 | `processGroupRecursiveLightTable()` | `$groups`, `$result`, `&$build`, `$grouping`, `$depth`, `$idx`, `$album_grp` | **array** | Traitement récursif groupement Views → structure Twig (albums, sous-groupes, formulaires actions) |
| 14 | `getTermSortConfiguration()` | `$groups`, `$result`, `$level`, `$grouping` | **array** | Récupère config tri termes (poids) depuis config album (field_media_album_av_grouping) |
| 15 | `buildAlbumDataFromGroup()` | `$rows`, `$group_index`, `$nid` | **array|null** | Construit données album (medias avec thumbnail/info) depuis rows groupées |
| 16 | `renderWithPerNodeGroupingLightTable()` | `$nid_field`, `&$build` | **array** | Mode "par album" : groupement par NID puis groupement spécifique par node |
| 17 | `getNidFieldName()` | *(aucun)* | **string|null** | Trouve le nom du champ NID dans les handlers de la vue |
| 18 | `getFieldValueFromRow()` | `$row` (object), `$field_name` (string) | **mixed** | Récupère valeur champ depuis row (entité, relationship, fallback handler) |
| 19 | `getFieldLabel()` | `$field_name` (string), `$entity` (EntityInterface) | **string** | Résout label lisible pour champ groupement (vocabulaire, label champ, fallback) |
| 19 | `injectSecurityTokens()` | `&$groups`, `$s_token`, `$render_id` | **void** | Injecte tokens HMAC/random récursivement dans structure groups/albums |

---

## Traits

### MediaTrait
📄 Fichier: `src/Traits/MediaTrait.php`

**Description**: Trait fournissant la logique commune pour gestion des métadonnées média et thumbnails.

| # | Méthode | Paramètres | Retour | Description |
|---|---------|-----------|--------|-------------|
| 1 | `getMediaThumbnail()` | `$media` (EntityInterface), `$style_name` (string = 'medium') | **array** | Récupère métadonnées vignette du média : URL, alt, title, dimensions |
| 2 | `getThumbnailSize()` | `$style_name` (string = 'medium') | **array** | Retourne width et height du style image configuré |
| 3 | `getMediaEntity()` | `$row` (ResultRow) | **MediaInterface\|null** | Récupère entité média depuis ligne résultat View |
| 4 | `getMediaReferenceField()` | `$entity` (EntityInterface) | **string\|null** | Trouve champ référençant médias dans entité |
| 3 | `getFileUrl()` | `$uri` (string) | **string** | Génère URL publique fichier depuis URI |

---

## Services

### MediaActionService
📄 Fichier: `src/Service/MediaActionService.php`

| # | Méthode | Paramètres | Retour | Description |
|---|---------|-----------|--------|-------------|
| 1 | `__construct()` | `$action_plugin_manager`, `$entity_type_manager`, `$current_user` | **void** | Constructeur - Injecte services actions, entités, utilisateur |
| 2 | `getAvailableActions()` | *(aucun)* | **array** | Retourne actions media configurables (ConfigurableActionBase) avec label, catégorie, description, prepare_js_function |
| 2 | `executeActionOnMedia()` | `$action_id` (string), `$media_ids` (array), `$configuration` (array) | **array** | Exécute action sur sélection médias : charge action, exécute sur chaque media, retourne success/message/executed_count |

---

## Contrôleurs

### MediaActionController
📄 Fichier: `src/Controller/MediaActionController.php`

| # | Méthode | Paramètres | Retour | Description |
|---|---------|-----------|--------|-------------|
| 1 | `__construct()` | `$media_action_service`, `$action_plugin_manager`, `$form_builder`, `$renderer` | **void** | Constructeur - Injecte 4 services |
| 2 | `create()` | `$container` (ContainerInterface) | **MediaActionController** | Factory method statique |
| 3 | `getMediaInfo()` | `$media_id` (int) | **JsonResponse** | Retourne infos media (url, alt, mime, type, dimensions, custom_fields) pour popup "More..." |
| 3 | `extractCustomMediaFields()` | `$media` (MediaInterface) | **array** | Extrait champs custom non-base du media (entity_reference, boolean, link, text, etc.) |
| 4 | `normalizeFieldItemList()` | `$items` (FieldItemListInterface), `$field_type` (string) | **string|null** | Normalise field item list en string lisible selon type (entity_ref, boolean, link, text, etc.) |
| 4 | `executeAction()` | `$request` (Request) | **JsonResponse** | Exécute action sur sélection media (via MediaActionService) |
| 5 | `getActionConfig()` | `$action_id` (string), `$request` (Request) | **JsonResponse** | Retourne formulaire config action (ConfigurableInterface) en JSON |
| 5 | `showActionDialog()` | `$action_id` (string), `$request` (Request) | **AjaxResponse** | Ouvre dialog AJAX avec formulaire config action (OpenDialogCommand) |
| 6 | `renderActionsToolbar()` | `$album_grp` (string), `$request` (Request) | **array** | Rend formulaire MediaLightTableActionsForm pour barre d'actions |

---

## Formulaires

### MediaLightTableActionsForm
📄 Fichier: `src/Form/MediaLightTableActionsForm.php`

| # | Méthode | Paramètres | Retour | Description |
|---|---------|-----------|--------|-------------|
| 1 | `getFormId()` | *(aucun)* | **string** | ID unique: 'media_album_light_table_actions_form' + album_grp |
| 2 | `buildForm()` | `$form`, `$form_state`, `$album_grp`, `$available_actions`, `$use_actions`, `$use_save_reorg` | **array** | Construit formulaire barre d'actions : info wrapper, counter, save button, action select + execute link |
| 3 | `saveAlbumReorganization()` | `&$form`, `$form_state` | **AjaxResponse** | Callback AJAX save : décode reorg_data, appelle MediaOrderService->saveMediaOrder(), retourne messages/commandes |
| 4 | `callbackExecuteAction()` | `&$form`, `$form_state` | **AjaxResponse** | Callback AJAX execute action : décode prepared_media_data, exécute action |

---

## 📊 Résumé statistique

| Catégorie | Total |
|-----------|-------|
| **Plugins Views Style** | 1 classe × 20 méthodes |
| **Traits** | 1 × 5 méthodes |
| **Services** | 1 classe × 2 méthodes |
| **Contrôleurs** | 1 classe × 7 méthodes |
| **Formulaires** | 1 classe × 4 méthodes |
| **Total fichiers PHP** | 8 |
| **Total fonctions/méthodes publiques** | **48+** |

---

## 🎯 Architecture du module

Ce module fournit un **plugin Views Style complet** pour galerie média légère avec :

1. **Grid responsive** (MediaAlbumLightTableStyle) - Configuration complète (colonnes, gap, alignment, thumbnail style, responsive, field mapping, CSS selectors)
2. **Groupage hiérarchique** - Support groupement par node, par taxonomie, groupement spécifique par album
3. **Drag-and-drop réorganisation** - Intégration SortableJS, sauvegarde ordre via MediaOrderService
4. **Actions groupées** - Toolbar actions (ajouter, déplacer, supprimer, trier, EXIF, etc.) via plugins Action
5. **Métadonnées média dynamiques** - Popup "More..." avec détails (fichier, taille, MIME, dimensions, champs custom)
6. **Prévisualisation** - Zoom/modal natif (CSS/JS inclus dans librairie media-light-table)
7. **Réorganisation persistée** - Sauvegarde ordre + groupement taxonomique via MediaOrderService
8. **Sécurité HMAC** - Tokens injectés récursivement pour téléchargements privés

---

## 🔧 Dépendances

**Modules requis:**
- `drupal:media`, `drupal:field`, `drupal:taxonomy`, `drupal:views`, `drupal:select2`
- `media_album_av_common` (services: AlbumGroupingConfigService, AlbumGroupingFieldsService, MediaOrderService, DirectoryService, MediaSaver, etc.)

**Librairies JS/CSS:**
- `media-light-table` (JS: manage-image, button, filters, more-info, edit-modal, selection; CSS: table, controls, groups, edit-modal, modal, actions, manage-image, selection)
- `media-light-table-actions` (JS: selection, CSS: actions)
- Dépendances: `core/drupal`, `core/once`, `media_album_av_common/sortablejs`, `media_album_av_common/image-throttle`

**Services injectés (plugin):**
- `file_url_generator`, `entity_type_manager`, `stream_wrapper_manager`, `grouping_config_service`

**Services injectés (controller):**
- `media_action_service`, `action_plugin_manager`, `form_builder`, `renderer`

---

## 🔗 Intégration avec autres modules

Ce module s'intègre avec :
- **media_album_av_common** - Services partagés (groupement, order, directory, actions)
- **media_drop** - View `media_drop_manage` utilise ce style
- **Views framework (Drupal core)** - Plugin style Views
- **Media entity system** - Entités et champs média
- **Actions system (Drupal core)** - Plugins Action configurables

---

## 🔧 Comment utiliser ce document

1. **Configurer l'apparence**: Consultez MediaAlbumLightTableStyle::buildOptionsForm()
2. **Gérer thumbnails**: Consultez MediaTrait::getMediaThumbnail()
3. **Récupérer métadonnées**: Consultez MediaTrait (getMediaEntity, getFileUrl, getMediaRowFullInfo)
4. **Configurer actions**: Consultez MediaActionService::getAvailableActions() + MediaActionController
5. **Personnaliser layout**: Modifiez defineOptions(), buildOptionsForm(), field_mapping, css_selectors
6. **Étendre groupement**: Consultez processGroupRecursiveLightTable(), renderWithPerNodeGroupingLightTable()

---

**Dernière mise à jour**: 30 novembre 2026