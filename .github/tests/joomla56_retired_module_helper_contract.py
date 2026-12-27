#!/usr/bin/env python3
"""Verify the retired module facades and the native runtime replacing them."""
from pathlib import Path
import importlib.util
import re
import sys

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location("builder", ROOT / ".github/scripts/build-joomla56-package.py")
builder = importlib.util.module_from_spec(spec)
spec.loader.exec_module(builder)
selected = set(sys.argv[1:]) or set(builder.SOURCE_RETIRED_MODULE_HELPERS)
assert selected <= set(builder.SOURCE_RETIRED_MODULE_HELPERS), selected
reviewed = {str(p) for p in builder.reviewed_unused_module_helpers(ROOT)}
assert selected <= reviewed, selected - reviewed
for old in sorted(selected):
    path = ROOT / old
    assert not path.exists() and not path.is_symlink(), old
    base = path.parents[2]
    module = base.name
    target = builder.NATIVE_MODULE_HELPER_TARGETS[module]
    helper = base / "src/Helper" / (target + ".php")
    dispatcher = base / "src/Dispatcher/Dispatcher.php"
    provider = base / "services/provider.php"
    h, d, p = (f.read_text(encoding="utf-8") for f in (helper, dispatcher, provider))
    assert f"getHelper('{target}')" in d, module
    assert "ModuleDispatcherFactory" in p and "HelperFactory" in p, module
    assert "isClient('site')" in d and "getApplication()" in d, module
    assert "Factory::getContainer()->get(DatabaseInterface::class)" in d, module
    assert "SportsManagementDatabaseResolver::resolve(" in h, module
    assert "DatabaseInterface" in h and "public function getData(" in h, module
    for code in (h, d, p):
        assert not re.search(r"Factory::get(?:Dbo|DBO|Application|User)\(|JFactory::|JLoader::|jimport\(", code), module
        assert all(t in code for t in ("@version", "@author", "@copyright", "@license")), module
    print(f"{module}: retired facade absent, native dispatcher/provider/helper verified")
