locals {
  ecr_lifecycle_policy = jsonencode({
    rules = [
      {
        rulePriority = 1
        description  = "Keep the 5 most recently pushed images"

        selection = {
          tagStatus   = "any"
          countType   = "imageCountMoreThan"
          countNumber = 5
        }

        action = {
          type = "expire"
        }
      }
    ]
  })
}

# Existing production image repositories
resource "aws_ecr_repository" "backend" {
  name                 = "zentra-backend"
  image_tag_mutability = "IMMUTABLE"
  force_delete         = false

  tags = {
    Project = "Zentra"
  }

  encryption_configuration {
    encryption_type = "AES256"
  }

  image_scanning_configuration {
    scan_on_push = false
  }
}

resource "aws_ecr_repository" "backend_nginx" {
  name                 = "zentra-backend-nginx"
  image_tag_mutability = "IMMUTABLE"
  force_delete         = false

  tags = {
    Project = "Zentra"
  }

  encryption_configuration {
    encryption_type = "AES256"
  }

  image_scanning_configuration {
    scan_on_push = false
  }
}

resource "aws_ecr_repository" "frontend" {
  name                 = "zentra-frontend"
  image_tag_mutability = "IMMUTABLE"
  force_delete         = false

  tags = {
    Project = "Zentra"
  }

  encryption_configuration {
    encryption_type = "AES256"
  }

  image_scanning_configuration {
    scan_on_push = false
  }
}

# New production gateway image repository
resource "aws_ecr_repository" "gateway" {
  name                 = "zentra-gateway"
  image_tag_mutability = "IMMUTABLE"
  force_delete         = false

  tags = {
    Project = "Zentra"
  }

  encryption_configuration {
    encryption_type = "AES256"
  }

  image_scanning_configuration {
    scan_on_push = false
  }
}

# Retain the five most recently pushed images
resource "aws_ecr_lifecycle_policy" "backend" {
  repository = aws_ecr_repository.backend.name
  policy     = local.ecr_lifecycle_policy
}

resource "aws_ecr_lifecycle_policy" "backend_nginx" {
  repository = aws_ecr_repository.backend_nginx.name
  policy     = local.ecr_lifecycle_policy
}

resource "aws_ecr_lifecycle_policy" "frontend" {
  repository = aws_ecr_repository.frontend.name
  policy     = local.ecr_lifecycle_policy
}

resource "aws_ecr_lifecycle_policy" "gateway" {
  repository = aws_ecr_repository.gateway.name
  policy     = local.ecr_lifecycle_policy
}

# Existing registry-wide scan-on-push configuration
resource "aws_ecr_registry_scanning_configuration" "main" {
  scan_type = "BASIC"

  rule {
    scan_frequency = "SCAN_ON_PUSH"

    repository_filter {
      filter      = "zentra-*"
      filter_type = "WILDCARD"
    }
  }
}
