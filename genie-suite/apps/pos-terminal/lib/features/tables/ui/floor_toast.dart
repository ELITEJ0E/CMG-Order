import 'package:flutter/widgets.dart';
import 'package:pos_terminal/core/widgets/toasts.dart';
import 'package:pos_terminal/features/tables/ui/floor_studio_panel.dart';

/// Where a toast shown over the floor sits: lifted above the area switch
/// and the zoom pill (the prototype's `#app:has(.k30-pg) .toast {bottom:
/// 90px}`), centred on the screen, which is the panel's centre too.
ToastPlacement floorToastPlacement(BuildContext context) =>
    (centerX: MediaQuery.sizeOf(context).width / 2, bottom: 90);

/// Where the floor editor's toasts sit: over the floor left of its panel.
ToastPlacement floorEditorToastPlacement(BuildContext context) => (
  centerX: (MediaQuery.sizeOf(context).width - FloorStudioPanel.room) / 2,
  bottom: 96,
);
