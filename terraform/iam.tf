# IAM role for the ARM64 production EC2
resource "aws_iam_role" "production_arm64_ec2" {
  name = "${var.project_name}-production-arm64-ec2-role"

  assume_role_policy = jsonencode({
    Version = "2012-10-17"

    Statement = [{
      Effect = "Allow"

      Principal = {
        Service = "ec2.amazonaws.com"
      }

      Action = "sts:AssumeRole"
    }]
  })

  tags = {
    Project      = var.project_name
    Environment  = "production"
    Architecture = "arm64"
  }
}

# Attach Systems Manager permissions to the ARM64 role
resource "aws_iam_role_policy_attachment" "production_arm64_ssm" {
  role = aws_iam_role.production_arm64_ec2.name

  policy_arn = "arn:aws:iam::aws:policy/AmazonSSMManagedInstanceCore"
}

# Allow the ARM64 server to pull Zentra images from ECR
resource "aws_iam_role_policy" "production_arm64_ecr" {
  name = "${var.project_name}-production-arm64-ecr-pull"
  role = aws_iam_role.production_arm64_ec2.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [
      {
        Sid      = "AuthenticateWithECR"
        Effect   = "Allow"
        Action   = "ecr:GetAuthorizationToken"
        Resource = "*"
      },
      {
        Sid    = "PullZentraImages"
        Effect = "Allow"

        Action = [
          "ecr:BatchCheckLayerAvailability",
          "ecr:BatchGetImage",
          "ecr:GetDownloadUrlForLayer"
        ]

        Resource = "arn:aws:ecr:${var.aws_region}:${data.aws_caller_identity.current.account_id}:repository/${var.project_name}-*"
      }
    ]
  })
}

# Allow the ARM64 application to use its dedicated S3 bucket
resource "aws_iam_role_policy" "production_arm64_s3" {
  name = "${var.project_name}-production-arm64-s3-access"
  role = aws_iam_role.production_arm64_ec2.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [
      {
        Sid      = "GetBucketLocation"
        Effect   = "Allow"
        Action   = "s3:GetBucketLocation"
        Resource = aws_s3_bucket.project_files.arn
      },
      {
        Sid    = "ListProjectFiles"
        Effect = "Allow"

        Action = [
          "s3:ListBucket"
        ]

        Resource = aws_s3_bucket.project_files.arn
      },
      {
        Sid    = "ManageProjectFiles"
        Effect = "Allow"

        Action = [
          "s3:GetObject",
          "s3:PutObject",
          "s3:DeleteObject",
          "s3:AbortMultipartUpload",
          "s3:ListMultipartUploadParts"
        ]

        Resource = "${aws_s3_bucket.project_files.arn}/*"
      }
    ]
  })
}

# Instance profile for the new ARM64 EC2
resource "aws_iam_instance_profile" "production_arm64" {
  name = "${var.project_name}-production-arm64-instance-profile"
  role = aws_iam_role.production_arm64_ec2.name
}

# NONPRODUCTION ARM64 EC2 IAM

# Dedicated nonproduction EC2 role
resource "aws_iam_role" "nonproduction_ec2" {
  name = "${var.project_name}-nonproduction-ec2-role"

  assume_role_policy = jsonencode({
    Version = "2012-10-17"

    Statement = [{
      Effect = "Allow"

      Principal = {
        Service = "ec2.amazonaws.com"
      }

      Action = "sts:AssumeRole"
    }]
  })

  tags = {
    Project      = var.project_name
    Environment  = "nonproduction"
    Architecture = "arm64"
  }
}

# Allow nonproduction EC2 to use Systems Manager
resource "aws_iam_role_policy_attachment" "nonproduction_ssm" {
  role = aws_iam_role.nonproduction_ec2.name

  policy_arn = "arn:aws:iam::aws:policy/AmazonSSMManagedInstanceCore"
}

# Allow nonproduction to pull Zentra images from ECR
resource "aws_iam_role_policy" "nonproduction_ecr" {
  name = "${var.project_name}-nonproduction-ecr-pull"
  role = aws_iam_role.nonproduction_ec2.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [
      {
        Sid      = "AuthenticateWithECR"
        Effect   = "Allow"
        Action   = "ecr:GetAuthorizationToken"
        Resource = "*"
      },
      {
        Sid    = "PullZentraImages"
        Effect = "Allow"

        Action = [
          "ecr:BatchCheckLayerAvailability",
          "ecr:BatchGetImage",
          "ecr:GetDownloadUrlForLayer"
        ]

        Resource = "arn:aws:ecr:${var.aws_region}:${data.aws_caller_identity.current.account_id}:repository/${var.project_name}-*"
      }
    ]
  })
}

# Allow access only to the nonproduction S3 bucket
resource "aws_iam_role_policy" "nonproduction_s3" {
  name = "${var.project_name}-nonproduction-s3-access"
  role = aws_iam_role.nonproduction_ec2.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [
      {
        Sid      = "GetBucketLocation"
        Effect   = "Allow"
        Action   = "s3:GetBucketLocation"
        Resource = aws_s3_bucket.nonproduction_files.arn
      },
      {
        Sid    = "ListNonproductionFiles"
        Effect = "Allow"
        Action = "s3:ListBucket"

        Resource = aws_s3_bucket.nonproduction_files.arn
      },
      {
        Sid    = "ManageNonproductionFiles"
        Effect = "Allow"

        Action = [
          "s3:GetObject",
          "s3:PutObject",
          "s3:DeleteObject",
          "s3:AbortMultipartUpload",
          "s3:ListMultipartUploadParts"
        ]

        Resource = "${aws_s3_bucket.nonproduction_files.arn}/*"
      }
    ]
  })
}

# Allow access only to nonproduction parameters
resource "aws_iam_role_policy" "nonproduction_secrets" {
  name = "${var.project_name}-nonproduction-secrets-read"
  role = aws_iam_role.nonproduction_ec2.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [{
      Sid    = "ReadNonproductionParameters"
      Effect = "Allow"

      Action = [
        "ssm:GetParameter",
        "ssm:GetParameters",
        "ssm:GetParametersByPath"
      ]

      Resource = [
        "arn:aws:ssm:${var.aws_region}:${data.aws_caller_identity.current.account_id}:parameter/${var.project_name}/nonproduction",
        "arn:aws:ssm:${var.aws_region}:${data.aws_caller_identity.current.account_id}:parameter/${var.project_name}/nonproduction/*"
      ]
    }]
  })
}

# Nonproduction EC2 instance profile
resource "aws_iam_instance_profile" "nonproduction" {
  name = "${var.project_name}-nonproduction-instance-profile"
  role = aws_iam_role.nonproduction_ec2.name
}

# Allow the ARM64 production server to send only from the verified Zentra sender
resource "aws_iam_role_policy" "production_arm64_ses" {
  name = "${var.project_name}-production-arm64-ses-send"
  role = aws_iam_role.production_arm64_ec2.id

  policy = jsonencode({
    Version = "2012-10-17"

    Statement = [{
      Sid    = "SendZentraTransactionalEmail"
      Effect = "Allow"
      Action = "ses:SendRawEmail"
      Resource = [
        "arn:aws:ses:${var.aws_region}:${data.aws_caller_identity.current.account_id}:identity/ifixzenterprise.com",
        "arn:aws:ses:${var.aws_region}:${data.aws_caller_identity.current.account_id}:identity/zentra.aether@gmail.com"
      ]

      Condition = {
        StringEquals = {
          "ses:FromAddress" = "notifications@ifixzenterprise.com"
        }
      }
    }]
  })
}
