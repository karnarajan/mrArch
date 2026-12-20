import 'package:flutter/foundation.dart';

import 'api.dart';

class AppState extends ChangeNotifier {
  AppState._();
  static final AppState instance = AppState._();

  bool ready = false;
  Map<String, dynamic>? user;
  Map<String, dynamic>? org;
  List<String> permissions = [];
  Map<String, String> roles = {};
  Map<String, dynamic>? catalog; // modules: switches and record types

  bool get signedIn => user != null;
  bool can(String p) => permissions.contains(p);
  bool get isSuperAdmin => user?['is_super_admin'] == true;
  String get status => org?['status'] ?? 'trial';
  bool get canWrite => org?['can_write'] == true;
  String get currency => org?['currency'] ?? 'INR';

  Future<void> start() async {
    Api.instance.onAccessProblem = (e) {
      if (e.status == 401) {
        signOutLocal();
      } else {
        refresh();
      }
    };
    await Api.instance.loadToken();
    if (Api.instance.token != null) {
      try {
        apply(await Api.instance.get('me'));
      } on ApiException catch (e) {
        if (e.status == 401) await Api.instance.saveToken(null);
      }
    }
    ready = true;
    notifyListeners();
  }

  void apply(Map<String, dynamic> profile) {
    user = profile['user'];
    org = profile['organisation'];
    permissions = List<String>.from(profile['permissions'] ?? []);
    roles = Map<String, String>.from(profile['roles'] ?? {});
    notifyListeners();
    loadCatalog();
  }

  List get enabledModules => [for (final m in (catalog?['modules'] as List? ?? [])) if (m['enabled'] == true) m];

  Future<void> loadCatalog() async {
    try {
      applyCatalog(await Api.instance.get('modules'));
    } catch (_) {}
  }

  void applyCatalog(Map<String, dynamic> c) {
    catalog = c;
    notifyListeners();
  }

  Future<void> signedInWith(Map<String, dynamic> res) async {
    await Api.instance.saveToken(res['token']);
    apply(res);
  }

  Future<void> refresh() async {
    try {
      apply(await Api.instance.get('me'));
    } catch (_) {}
  }

  Future<void> signOut() async {
    try {
      await Api.instance.post('auth/logout');
    } catch (_) {}
    await signOutLocal();
  }

  Future<void> signOutLocal() async {
    await Api.instance.saveToken(null);
    user = null;
    org = null;
    catalog = null;
    permissions = [];
    notifyListeners();
  }
}
