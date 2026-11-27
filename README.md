# Layout Builder Block Restrictions

Configure which roles cannot change selected blocks in Layout Builder. This
standalone module has no ASU, Webspark, theme, or site-specific dependencies.

## Requirements and installation

Drupal 10.3+ or Drupal 11, with Layout Builder, Custom Block, and User enabled.
Place this directory in your site's modules directory and enable
`layout_builder_block_restrictions` through Extend or Drush.

The module machine name is `layout_builder_block_restrictions`. When replacing
an existing `layout_builder_role_locks` installation, back up its settings and
role permission assignments before uninstalling it. Install this module, restore
the rules and allowed categories under the new settings name, and replace the
old administration and bypass permissions with their corresponding new names.
Uninstalling the old module without a backup removes its saved settings.

## Configuration

1. Give trusted administrators **Administer Layout Builder block restrictions**.
2. Open `/admin/config/content/layout-builder-block-restrictions`, under Configuration
   > Content authoring > Layout Builder Block Restrictions.
   You can also open Extend (`/admin/modules`), expand this module's details,
   and click **Configure** (the settings icon). Drupal shows this link only
   after installation and only to users with the administration permission.
3. Select a block and the roles to restrict. Choices combine Layout Builder's
   filtered Add block and Create content block lists across enabled content
   displays and their configured sections and regions. Core context filtering
   and installed Layout Builder restriction filters are applied. Consequently,
   unrelated entity fields, such as comment fields, are not included merely
   because their plugins exist. The site's `allowed_categories` configuration
   can further limit the list to specified category labels. An empty list allows
   all Layout Builder-offered categories, including CTools where available.
   Category keys use untranslated labels (for example, `Lists (Views)`) so a
   user's interface language does not change the allowed categories. This
   setting can be managed through Drupal's configuration import/export tools;
   saving role rules preserves it.
   This site-wide union can include blocks available in one layout but not
   another. It uses default displays, not every individual page override or
   third-party section storage implementation. No enabled layouts means no
   available choices. Inline block choices are presented as custom block types
   under the **Custom block** category.
4. Use **Add another rule** for additional selections. Save configuration.
   Use **Remove** beside a rule, then **Save configuration** to delete it.
   Removing a row preserves the other rows and their unsaved changes. Adding a
   row afterward does not restore deleted rows. Clearing a row's block selection
   also removes it on save.
5. Export configuration through Drupal's configuration management workflow.

Type rules cover all inline and reusable instances of that custom block type.
Inline instances are matched by type, not by individual placement UUID.
Plugin rules match that plugin wherever it is placed; they are not scoped to one
page. Individual reusable block rules match the block UUID, which must also
exist on the destination site when importing configuration.

Example: select **Sidebar Menu** and the **Editor** role to restrict all sidebar
menu blocks of that type.

## Behavior

- Configure, move (including drag), and remove operations are denied, and the
  matching preview's contextual actions and drag handle are removed.
- Removing a section that contains a restricted block is denied.
- Direct update and delete access to matching custom block content is denied.
- Published content remains visible. View access and existing layout access
  checks remain the responsibility of Drupal and other modules.
- Adding new blocks is unchanged. Rules are global across layouts on this site.
- Any matching role restricts a multi-role user. **Bypass Layout Builder block
  restrictions** overrides these restrictions; it does not grant Drupal's other editing
  permissions. Drupal's administrator role and UID 1 may implicitly bypass.
- This is an editing workflow restriction, not an immutable-content mechanism.
  Full layout reset/revert, deleting the containing page, configuration import,
  custom code, and third-party layout operations are outside its scope.

## Existing CFO module

The CFO Sidebar Menu Access module is unchanged. If both modules are enabled,
both sets of restrictions apply independently. After verifying equivalent rules,
an administrator can uninstall the old module manually. No roles, blocks, or
old settings are migrated or deleted automatically.

## Testing

Unit tests are in `tests/src/Unit`. Also verify the configuration form and block
actions using an ordinary editor account, not UID 1 or an administrator account
that receives bypass permissions automatically.

## Contribution status

This is a candidate module, not a published Drupal.org project. The machine name
is provisional; confirm availability and compare Layout Builder Advanced
Permissions, Layout Builder Restrictions by Role, and Layout Builder Lock before
creating a project. No Drupal.org acceptance or security coverage is implied.

License: GPL-2.0-or-later. See LICENSE.txt.
