from dlt.common.normalizers.naming.direct import NamingConvention


def direct_naming_convention() -> NamingConvention:
    """Case-sensitive naming matching ``[schema] naming = \"direct\"`` in config."""
    return NamingConvention()
