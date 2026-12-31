# Get the AWS account ID for a unique bucket name
data "aws_caller_identity" "current" {}

# MAIN STORAGE BUCKET FOR ZENTRA
resource "aws_s3_bucket" "project_files" {
  bucket = "${var.project_name}-files-${data.aws_caller_identity.current.account_id}-${var.aws_region}"

  tags = {
    Name    = "${var.project_name}-files"
    Project = var.project_name
    Purpose = "Application uploads and ETL source files"
  }

  # Protect stored client files from accidental deletion
  lifecycle {
    prevent_destroy = true
  }
}

# Block all public access
resource "aws_s3_bucket_public_access_block" "project_files" {
  bucket = aws_s3_bucket.project_files.id

  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

# Enforce bucket ownership and disable ACLs
resource "aws_s3_bucket_ownership_controls" "project_files" {
  bucket = aws_s3_bucket.project_files.id

  rule {
    object_ownership = "BucketOwnerEnforced"
  }
}

# Enable server-side encryption
resource "aws_s3_bucket_server_side_encryption_configuration" "project_files" {
  bucket = aws_s3_bucket.project_files.id

  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm = "AES256"
    }
  }
}

# Keep previous versions of application files
resource "aws_s3_bucket_versioning" "project_files" {
  bucket = aws_s3_bucket.project_files.id

  versioning_configuration {
    status = "Enabled"
  }
}

# Require encrypted connections to the application bucket
resource "aws_s3_bucket_policy" "project_files_tls" {
  bucket = aws_s3_bucket.project_files.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [{
      Sid       = "DenyInsecureTransport"
      Effect    = "Deny"
      Principal = "*"
      Action    = "s3:*"

      Resource = [
        aws_s3_bucket.project_files.arn,
        "${aws_s3_bucket.project_files.arn}/*"
      ]

      Condition = {
        Bool = {
          "aws:SecureTransport" = "false"
        }
      }
    }]
  })
}

# NONPRODUCTION APPLICATION STORAGE

resource "aws_s3_bucket" "nonproduction_files" {
  bucket = "${var.project_name}-nonproduction-files-${data.aws_caller_identity.current.account_id}-${var.aws_region}"

  tags = {
    Name        = "${var.project_name}-nonproduction-files"
    Project     = var.project_name
    Purpose     = "Nonproduction application files"
    Environment = "nonproduction"
  }

  lifecycle {
    prevent_destroy = true
  }
}

# Block all public access
resource "aws_s3_bucket_public_access_block" "nonproduction_files" {
  bucket = aws_s3_bucket.nonproduction_files.id

  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

# Enforce bucket ownership and disable ACLs
resource "aws_s3_bucket_ownership_controls" "nonproduction_files" {
  bucket = aws_s3_bucket.nonproduction_files.id

  rule {
    object_ownership = "BucketOwnerEnforced"
  }
}

# Enable server-side encryption
resource "aws_s3_bucket_server_side_encryption_configuration" "nonproduction_files" {
  bucket = aws_s3_bucket.nonproduction_files.id

  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm = "AES256"
    }
  }
}

# Enable versioning
resource "aws_s3_bucket_versioning" "nonproduction_files" {
  bucket = aws_s3_bucket.nonproduction_files.id

  versioning_configuration {
    status = "Enabled"
  }
}

# Require encrypted connections
resource "aws_s3_bucket_policy" "nonproduction_files_tls" {
  bucket = aws_s3_bucket.nonproduction_files.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [{
      Sid       = "DenyInsecureTransport"
      Effect    = "Deny"
      Principal = "*"
      Action    = "s3:*"

      Resource = [
        aws_s3_bucket.nonproduction_files.arn,
        "${aws_s3_bucket.nonproduction_files.arn}/*"
      ]

      Condition = {
        Bool = {
          "aws:SecureTransport" = "false"
        }
      }
    }]
  })
}