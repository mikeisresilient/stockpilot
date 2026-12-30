class ProductCategory {
  const ProductCategory({
    required this.id,
    required this.name,
    required this.slug,
    required this.status,
    this.description,
  });

  final int id;
  final String name;
  final String slug;
  final String status;
  final String? description;

  factory ProductCategory.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid product category response.');
    }
    return ProductCategory(
      id: id,
      name: name,
      slug: json['slug']?.toString() ?? '',
      status: json['status']?.toString() ?? 'active',
      description: json['description']?.toString(),
    );
  }
}

class ProductRecord {
  const ProductRecord({
    required this.id,
    required this.name,
    required this.sku,
    required this.unit,
    required this.costPrice,
    required this.sellingPrice,
    required this.status,
    this.categoryId,
    this.categoryName,
    this.barcode,
    this.description,
  });

  final int id;
  final String name;
  final String sku;
  final String unit;
  final String costPrice;
  final String sellingPrice;
  final String status;
  final int? categoryId;
  final String? categoryName;
  final String? barcode;
  final String? description;

  factory ProductRecord.fromJson(Map<String, dynamic> json) {
    final id = _asInt(json['id']);
    final name = json['name'];
    if (id == null || name is! String) {
      throw const FormatException('Invalid product response.');
    }
    final category = _asMapOrNull(json['category']);
    return ProductRecord(
      id: id,
      name: name,
      sku: json['sku']?.toString() ?? '',
      unit: json['unit']?.toString() ?? 'piece',
      costPrice: json['cost_price']?.toString() ?? '0.00',
      sellingPrice: json['selling_price']?.toString() ?? '0.00',
      status: json['status']?.toString() ?? 'active',
      categoryId: _asInt(json['category_id']),
      categoryName: category?['name']?.toString(),
      barcode: json['barcode']?.toString(),
      description: json['description']?.toString(),
    );
  }
}

class ProductsPage {
  const ProductsPage({
    required this.items,
    required this.total,
    required this.currentPage,
    required this.lastPage,
  });

  final List<ProductRecord> items;
  final int total;
  final int currentPage;
  final int lastPage;

  factory ProductsPage.fromJson(Map<String, dynamic> json) {
    final rawItems = json['data'];
    final meta = _asMapOrNull(json['meta']) ?? const <String, dynamic>{};
    if (rawItems is! List) {
      throw const FormatException('Invalid products list response.');
    }
    return ProductsPage(
      items: rawItems
          .map((item) => ProductRecord.fromJson(_asMap(item)))
          .toList(growable: false),
      total: _asInt(meta['total']) ?? rawItems.length,
      currentPage: _asInt(meta['current_page']) ?? 1,
      lastPage: _asInt(meta['last_page']) ?? 1,
    );
  }
}

class ProductQuery {
  const ProductQuery({
    required this.businessId,
    this.search = '',
    this.status,
    this.categoryId,
    this.page = 1,
  });

  final int businessId;
  final String search;
  final String? status;
  final int? categoryId;
  final int page;

  @override
  bool operator ==(Object other) =>
      other is ProductQuery &&
      other.businessId == businessId &&
      other.search == search &&
      other.status == status &&
      other.categoryId == categoryId &&
      other.page == page;

  @override
  int get hashCode => Object.hash(businessId, search, status, categoryId, page);
}

Map<String, dynamic> _asMap(Object? value) {
  if (value is Map<String, dynamic>) return value;
  if (value is Map) {
    return value.map((key, value) => MapEntry(key.toString(), value));
  }
  throw const FormatException('Invalid object in products response.');
}

Map<String, dynamic>? _asMapOrNull(Object? value) {
  if (value == null) return null;
  return _asMap(value);
}

int? _asInt(Object? value) {
  if (value is int) return value;
  if (value is num) return value.toInt();
  if (value is String) return int.tryParse(value);
  return null;
}
